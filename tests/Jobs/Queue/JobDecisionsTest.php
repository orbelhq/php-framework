<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Queue;

use Orbel\Jobs\Queue\JobDecisions;
use Orbel\Jobs\Queue\JobGroup;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class JobDecisionsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTriesAJobAgainAsANewOne(string $server): void
    {
        $workshop = self::workshopWithJobsSetAside($server, 1);
        $id = $workshop->firstJob()->text('id');

        self::assertTrue(self::decisions($workshop)->retry($id));

        $job = $workshop->firstJob();
        self::assertSame([0, 0], [$job->integer('failures'), $job->integer('unfinished_attempts')]);
        self::assertTrue($job->isEmpty('first_attempt_at'));
        self::assertTrue($workshop->work());
        self::assertSame([], $workshop->jobs());
    }

    public function testKeepsTheNumberOfAttempts(): void
    {
        $workshop = self::workshopWithJobsSetAside('sqlite:', 1);

        self::decisions($workshop)->retry($workshop->firstJob()->text('id'));

        self::assertSame(3, $workshop->firstJob()->integer('attempts'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTriesAJobThatFailedWithoutWaiting(string $server): void
    {
        $workshop = self::workshopWithJobsSetAside($server, 1);
        $workshop->base->prepare(
            "UPDATE background_jobs SET available_at = '2999-01-01 00:00:00.000', unfinished_attempts = 0",
        );

        self::assertTrue(self::decisions($workshop)->retry($workshop->firstJob()->text('id')));
        self::assertTrue($workshop->work());
    }

    public function testLeavesAJobThatNeverFailed(): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static function (): void {});
        $workshop->record('b1');

        self::assertFalse(self::decisions($workshop)->retry($workshop->firstJob()->text('id')));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesAJobThatAWorkerDoes(string $server): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        $workshop->queue()->take($workshop->firstAction()->declared);
        $id = $workshop->firstJob()->text('id');

        self::assertFalse(self::decisions($workshop)->retry($id));
        self::assertFalse(self::decisions($workshop)->discard($id));
        self::assertCount(1, $workshop->jobs());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotWaitForAJobThatAWorkerHolds(string $server): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        [$id, $decisions] = [$workshop->firstJob()->text('id'), self::decisions($workshop)];
        $isTriedAgain = true;
        $start = hrtime(true);

        $workshop->base->whileAnotherHolds(
            'SELECT id FROM background_jobs',
            static function () use ($decisions, $id, &$isTriedAgain): void {
                $isTriedAgain = $decisions->retry($id);
                $decisions->discard($id);
            },
        );

        self::assertFalse($isTriedAgain);
        self::assertLessThan(1_000_000_000, hrtime(true) - $start);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDecidesOfAJobWhoseWorkerStopped(string $server): void
    {
        $workshop = self::workshopWithJobsSetAside($server, 1);
        $id = $workshop->firstJob()->text('id');
        $stopWorker = static fn() => $workshop->base->prepare(
            "UPDATE background_jobs SET available_at = '2020-01-01 00:00:00.000', unfinished_attempts = 1",
        );

        $stopWorker();
        self::assertTrue(self::decisions($workshop)->retry($id));

        $stopWorker();
        self::assertTrue(self::decisions($workshop)->discard($id));
    }

    #[TestWith(['WrapBread', 'BreadSold'], 'another action')]
    #[TestWith(['SellBread', 'BreadBaked'], 'another event')]
    public function testLeavesTheOtherJobs(string $action, string $event): void
    {
        $workshop = self::workshopWithJobsSetAside('sqlite:', 1);

        self::assertSame(0, self::decisions($workshop)->retryAll(new JobGroup($action, $event, 0, 0, 1)));
        self::assertTrue($workshop->firstJob()->isEmpty('available_at'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTriesAllTheJobsAgainInSeveralParts(string $server): void
    {
        $workshop = self::workshopWithJobsSetAside($server, 501);

        self::assertSame(501, self::decisions($workshop)->retryAll(self::sales()));

        $left = array_filter($workshop->jobs(), static fn($job): bool => $job->isEmpty('available_at'));
        self::assertSame([], $left);
    }

    public function testHasNothingToTryAgain(): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static function (): void {});

        self::assertSame(0, self::decisions($workshop)->retryAll(self::sales()));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesAJobUp(string $server): void
    {
        $workshop = self::workshopWithJobsSetAside($server, 1);
        $id = $workshop->firstJob()->text('id');

        self::assertTrue(self::decisions($workshop)->discard($id));
        self::assertFalse(self::decisions($workshop)->discard($id));
        self::assertSame([], $workshop->jobs());
    }

    private static function sales(): JobGroup
    {
        return new JobGroup('SellBread', 'BreadSold', 0, 0, 1);
    }

    private static function decisions(Workshop $workshop): JobDecisions
    {
        return new JobDecisions($workshop->base->transaction);
    }

    private static function workshopWithJobsSetAside(string $server, int $jobs): Workshop
    {
        $base = TestDatabase::withCrates($server);
        $workshop = Workshop::selling($base, static function (): void {});
        array_map(static fn(int $number) => $workshop->record("b{$number}"), range(1, $jobs));
        $base->prepare(
            'UPDATE background_jobs SET available_at = NULL, first_attempt_at = occurred_at, attempts = 3, '
            . 'failures = 2, unfinished_attempts = 1',
        );

        return $workshop;
    }
}

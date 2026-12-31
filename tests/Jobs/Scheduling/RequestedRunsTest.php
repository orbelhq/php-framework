<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use InvalidArgumentException;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\RequestedRuns;
use Orbel\Persistence\Row;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RequestedRunsTest extends TestCase
{
    private const string TIMES = 'SELECT available_at FROM background_jobs';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStartsAScheduleBeforeItsTime(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::assertSame(1, self::ofASchedule($base)->start('CountBread'));

        $jobs = $base->reads()->rows('SELECT action, event FROM background_jobs');
        self::assertSame([['CountBread', Schedule::TIME]], array_map(
            static fn(Row $job): array => [$job->text('action'), $job->text('event')],
            $jobs,
        ));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotStartAScheduleThatStillRuns(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::ofASchedule($base)->start('CountBread');
        $base->prepare("UPDATE background_jobs SET unfinished_attempts = 1, available_at = '2100-01-01 00:00:00'");

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('CountBread still runs, and never runs twice at the same time (F14).');

        self::ofASchedule($base)->start('CountBread');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStartsTheJobsOfADelayedListener(string $server): void
    {
        $workshop = self::laterThan('24 hours', TestDatabase::withCrates($server));
        array_map(static fn(string $bread) => $workshop->record($bread), ['b1', 'b2']);

        self::assertSame(2, self::of($workshop)->start('SellBread'));

        $times = array_map(self::isOver(...), $workshop->base->reads()->rows(self::TIMES));
        self::assertSame([true, true], $times);
    }

    public function testStartsNeitherAnotherActionNorAnotherEvent(): void
    {
        $workshop = self::laterThan('24 hours', TestDatabase::withCrates('sqlite:'));
        array_map(static fn(string $bread) => $workshop->record($bread), ['b1', 'b2']);
        $first = $workshop->firstJob()->text('id');
        $workshop->base->prepare("UPDATE background_jobs SET action = 'WrapBread' WHERE id = '{$first}'");
        $workshop->base->prepare("UPDATE background_jobs SET event = 'BreadBaked' WHERE id <> '{$first}'");

        self::assertSame(0, self::of($workshop)->start('SellBread'));
    }

    public function testStartsTheScheduleAndTheDelayedJobsOfAnAction(): void
    {
        $workshop = self::laterThan('24 hours', TestDatabase::withCrates('sqlite:'));
        $workshop->record('b1');
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::every('1 hour', SellBread::class));
        $runs = new RequestedRuns($workshop->base->transaction, [$schedule], self::listenersOf($workshop));

        self::assertSame(2, $runs->start('SellBread'));
    }

    /** One that failed has its own word, `jobs retry`. */
    #[TestWith(['available_at = NULL'], 'set aside')]
    #[TestWith(["attempts = 1, failures = 1, available_at = '2100-01-01 00:00:00'"], 'waits for its next try')]
    #[TestWith(["attempts = 1, unfinished_attempts = 1, available_at = '2100-01-01 00:00:00'"], 'in progress')]
    public function testLeavesAJobThatHasBegun(string $state): void
    {
        $workshop = self::laterThan('24 hours', TestDatabase::withCrates('sqlite:'));
        $workshop->record('b1');
        $workshop->base->prepare("UPDATE background_jobs SET {$state}");

        self::assertSame(0, self::of($workshop)->start('SellBread'));
    }

    /** 1,024 jobs: `transaction_locks` has as many lines. */
    public function testStartsThousandsOfJobsInSeveralParts(): void
    {
        $workshop = self::laterThan('24 hours', TestDatabase::withCrates('sqlite:'));
        $workshop->record('b1');
        $workshop->base->prepare(
            'INSERT INTO background_jobs SELECT slot, event_id, event, action, payload, trace, domain, aggregate, '
            . 'position, occurred_at, available_at, attempts, failures, unfinished_attempts, first_attempt_at, '
            . 'called_services FROM transaction_locks, background_jobs',
        );

        self::assertSame(1_025, self::of($workshop)->start('SellBread'));
    }

    #[TestWith(['WrapBread'], 'no such action')]
    #[TestWith(['SellBread'], 'an action that never waits')]
    public function testRefusesWhatHasNoTime(string $action): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static function (): void {});

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs("No schedule and no listener with after() is named \"{$action}\" (F1).");

        self::of($workshop)->start($action);
    }

    private static function ofASchedule(TestDatabase $base): RequestedRuns
    {
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::every('1 hour', CountBread::class));

        return new RequestedRuns($base->transaction, [$schedule], []);
    }

    private static function laterThan(string $delay, TestDatabase $base): Workshop
    {
        $choose = static fn(Listen $listener): Listen => $listener->after($delay);

        return Workshop::sellingWith($base, $choose, static function (): void {});
    }

    private static function of(Workshop $workshop): RequestedRuns
    {
        return new RequestedRuns($workshop->base->transaction, [], self::listenersOf($workshop));
    }

    /** @return list<Listen> */
    private static function listenersOf(Workshop $workshop): array
    {
        $declared = array_column($workshop->actions, 'declared');

        return array_values(array_filter($declared, static fn(object $job): bool => $job instanceof Listen));
    }

    private static function isOver(Row $job): bool
    {
        return $job->time('available_at')->getTimestamp() <= time() + 5;
    }
}

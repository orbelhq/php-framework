<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Queue;

use Closure;
use Orbel\Jobs\Execution\Job;
use Orbel\Jobs\Execution\NextAttempt;
use Orbel\Jobs\Listen;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class JobQueueTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesAJobToOneWorker(string $server): void
    {
        $workshop = self::workshop($server, self::oneSale(...));
        $workshop->record('b1');

        $first = $workshop->tryToTake();
        $second = $workshop->tryToTake($workshop->base->again());

        self::assertSame(['{"breadId":"b1"}', null], [$first?->payload, $second]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testPassesOverAJobThatAnotherWorkerIsTaking(string $server): void
    {
        if ($server === 'sqlite:') {
            // Its transactions that write come one after the other, so no line is ever held by another one.
            self::assertSame('', TestDatabase::empty($server)->connection->engine->forUpdateSkipLocked());

            return;
        }

        $workshop = self::workshop($server, self::oneSale(...));
        $workshop->record('b1');
        $workshop->record('b2');
        $other = $workshop->base->again();
        $taken = $workshop->base->transaction->run(static function () use ($workshop, $other): ?Job {
            $held = 'SELECT id FROM background_jobs WHERE aggregate = ?';
            $workshop->base->transaction->rowsForUpdate($held, 'breads b1');

            return $workshop->tryToTake($other);
        });

        self::assertSame('{"breadId":"b2"}', $taken?->payload);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheNextEventsOfTheSameAggregateWaiting(string $server): void
    {
        $workshop = self::workshop($server, self::oneSale(...));
        $sold = new BreadSold(new BreadId('b1'));
        $workshop->record('b1', [$sold, $sold]);
        $workshop->record('b2');

        $taken = [$workshop->tryToTake()?->payload, $workshop->tryToTake()?->payload];
        sort($taken);

        self::assertSame(['{"breadId":"b1"}', '{"breadId":"b2"}'], $taken);
        self::assertNull($workshop->tryToTake());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsAJobForOneAndAHalfTimesItsLimit(string $server): void
    {
        $workshop = self::workshop(
            $server,
            static fn(): Listen => Listen::to('BreadSold', SellBread::class)->timeout('2 minutes'),
        );
        $workshop->record('b1');
        $job = $workshop->take();

        $row = $workshop->firstJob();

        self::assertSame(
            180_000,
            (int) $row->time('available_at')->format('Uv') - (int) $row->time('first_attempt_at')->format('Uv'),
        );
        self::assertSame([1, 0, 1], [$job->attempt->number, $job->attempt->failures, $job->attempt->unfinished]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testIgnoresAWorkerThatWakesUpTooLate(string $server): void
    {
        $workshop = self::workshop($server, self::oneSale(...));
        $workshop->record('b1');
        $queue = $workshop->queue();
        $old = $workshop->take();
        $workshop->base->prepare("UPDATE background_jobs SET available_at = '2026-01-01 00:00:00'");
        $new = $workshop->take();

        $queue->giveBack($old, NextAttempt::setAside());
        $isRemoved = $workshop->base->transaction->run(static fn(): bool => $queue->remove($old));

        self::assertFalse($isRemoved);
        self::assertFalse($workshop->firstJob()->isEmpty('available_at'));
        self::assertTrue($workshop->base->transaction->run(static fn(): bool => $queue->remove($new)));
        self::assertSame([], $workshop->jobs());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNeverGivesAJobThatIsSetAside(string $server): void
    {
        $workshop = self::workshop($server, self::oneSale(...));
        $workshop->record('b1');
        $queue = $workshop->queue();
        $job = $workshop->take();

        $queue->giveBack($job, NextAttempt::setAside());

        self::assertSame([[], null], [$workshop->ready(), $workshop->tryToTake()]);
        self::assertCount(1, $workshop->jobs());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsAFailureAndNotAPostponement(string $server): void
    {
        $workshop = self::workshop($server, self::oneSale(...));
        $workshop->record('b1');
        $queue = $workshop->queue();

        foreach ([NextAttempt::afterAFailure(0), NextAttempt::postponed(0)] as $next) {
            $job = $workshop->take();
            $queue->giveBack($job, $next);
        }

        $job = $workshop->take();

        self::assertSame(
            [3, 1, 1],
            [$job->attempt->number, $job->attempt->failures, $job->attempt->unfinished],
        );
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLimitsTheJobsOfAListenerAtTheSameTime(string $server): void
    {
        $workshop = self::workshop(
            $server,
            static fn(): Listen => Listen::to('BreadSold', SellBread::class)->concurrency(2),
        );
        array_map($workshop->record(...), ['b1', 'b2', 'b3']);
        $first = $workshop->take();
        self::assertNotNull($workshop->tryToTake($workshop->base->again()));

        self::assertNull($workshop->tryToTake());

        $workshop->base->transaction->run(static fn(): bool => $workshop->queue()->remove($first));

        self::assertNotNull($workshop->tryToTake());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotWaitForTheLockOfAListener(string $server): void
    {
        $workshop = self::atMostOnce($server);
        $workshop->record('b1');
        $slot = crc32('concurrency of SellBread BreadSold') % 1_024;
        $isTaken = false;
        $start = hrtime(true);

        $workshop->base->whileAnotherHolds(
            "SELECT slot FROM transaction_locks WHERE slot = {$slot}",
            static function () use ($workshop, &$isTaken): void {
                $isTaken = $workshop->tryToTake() !== null;
            },
        );

        self::assertSame($workshop->base->connection->engine->hasOneWriter(), $isTaken);
        self::assertLessThan(1_000_000_000, hrtime(true) - $start);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNamesTheLockThatTheDatabaseDoesNotHave(string $server): void
    {
        $workshop = self::atMostOnce($server);
        $workshop->record('b1');
        $workshop->base->prepare('DELETE FROM transaction_locks');

        $this->expectExceptionMessage('The table transaction_locks has no line');

        $workshop->tryToTake();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotCountAJobThatWaitsForItsNextAttempt(string $server): void
    {
        $workshop = self::atMostOnce($server);
        array_map($workshop->record(...), ['b1', 'b2']);

        $workshop->queue()->giveBack($workshop->take(), NextAttempt::afterAFailure(5_000));

        self::assertNotNull($workshop->tryToTake());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesFirstTheJobThatWaitsForTheLongestTime(string $server): void
    {
        $workshop = self::workshop($server, self::oneSale(...));
        array_map($workshop->record(...), ['b1', 'b2', 'b3']);
        $workshop->base->prepare(
            "UPDATE background_jobs SET available_at = '2026-01-01 00:00:00' WHERE aggregate = 'breads b2'",
        );

        self::assertSame('{"breadId":"b2"}', $workshop->take()->payload);
    }

    private static function atMostOnce(string $server): Workshop
    {
        return self::workshop(
            $server,
            static fn(): Listen => Listen::to('BreadSold', SellBread::class)->concurrency(1),
        );
    }

    private static function sellNothing(): void {}

    private static function oneSale(): void
    {
        Listen::to('BreadSold', SellBread::class);
    }

    /** @param Closure(): mixed $declare */
    private static function workshop(string $server, Closure $declare): Workshop
    {
        return new Workshop(TestDatabase::withCrates($server), Declared::by($declare), self::sellNothing(...));
    }
}

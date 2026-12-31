<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Closure;
use Orbel\Config\MemoryLimit;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Worker\Heartbeat;
use Orbel\Jobs\Worker\WorkerGroup;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SplQueue;

final class WorkerGroupTest extends TestCase
{
    /** A file with one letter for each place that opened. */
    private static string $starts = '';

    #[Override]
    protected function setUp(): void
    {
        self::$starts = Workshop::folder() . '/starts';
        file_put_contents(self::$starts, '');

        if (file_exists(self::$starts . '-first')) {
            unlink(self::$starts . '-first');
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        Children::leaveTheSignals();
    }

    public function testOpensFourPlacesAndStopsThem(): void
    {
        $events = self::runUntil(4, self::waitForTheOrder(...));

        self::assertSame(4, self::started());
        self::assertSame(['sys_startup', 'sys_shutdown'], $events);
    }

    #[TestWith(['sqlite:data/app.db', 1])]
    #[TestWith(['mysql://root@127.0.0.1/app', 4])]
    #[TestWith(['postgresql://root@127.0.0.1/app', 4])]
    public function testHasOnePlaceWhereJobsCannotWriteTogether(string $address, int $places): void
    {
        self::assertSame($places, WorkerGroup::places(DatabaseUrl::engine('DATABASE_URL', $address, [])));
    }

    public function testNamesItsProcesses(): void
    {
        Reader::ofTheLogs();
        $signals = new WorkerSignals();
        $group = self::group($signals, self::waitForTheOrder(...));
        $processes = [];

        $group->run(static function () use ($group, $signals, &$processes): void {
            usleep(5_000);
            $processes = $signals->isStopping ? $processes : $group->processes();
            self::stopWhen(self::started() >= 4, $signals);
        }, MemoryLimit::of('256MB'));

        self::assertSame(posix_getpid(), array_first($processes));
        self::assertCount(5, array_unique($processes));
    }

    /** An answer of the health check takes a part of the memory that they share. */
    public function testCountsTheProcessThatAsks(): void
    {
        $group = new WorkerGroup('', 1, new WorkerSignals(), static function (): void {});
        $file = (string) tempnam(sys_get_temp_dir(), 'processes-');

        Children::waitForEnd(Children::start(static function () use ($group, $file): void {
            file_put_contents($file, posix_getpid() . ' ' . implode(' ', $group->processes()));
        }));

        $ids = explode(' ', (string) file_get_contents($file));
        self::assertSame([(string) posix_getpid(), $ids[0]], array_slice($ids, 1));
    }

    public function testReplacesAPlaceThatDied(): void
    {
        $start = hrtime(true);

        $events = self::runUntil(5, static function (Heartbeat $heartbeat): void {
            self::isFirst() ? $heartbeat->promise(60_000) : self::waitForTheOrder($heartbeat);
        });

        self::assertContains('sys_crash', $events);
        self::assertGreaterThan(1_000_000_000, hrtime(true) - $start);
    }

    public function testReplacesAPlaceThatDoesNotMoveAnyMore(): void
    {
        $events = self::runUntil(8, static function (Heartbeat $heartbeat): void {
            $heartbeat->promise(500);
            sleep(20);
        });

        self::assertContains('sys_crash', $events);
    }

    public function testKillsAPlaceThatIgnoresTheOrderToStop(): void
    {
        $start = hrtime(true);

        self::runUntil(4, static function (Heartbeat $heartbeat): void {
            pcntl_signal(SIGTERM, SIG_IGN);
            $heartbeat->promise(60_000);
            sleep(20);
        });

        self::assertLessThan(10_000_000_000, hrtime(true) - $start);
    }

    public function testIsAliveWhileOnePlaceMoves(): void
    {
        self::assertNotContains(false, self::looks(self::waitForTheOrder(...), seconds: 2));
    }

    public function testIsAliveWhileAPlaceIsReplaced(): void
    {
        self::assertNotContains(false, self::looks(static fn(Heartbeat $heartbeat) => $heartbeat->promise(60_000), 3));
    }

    public function testIsDeadWhenNoPlaceMovesAnyMore(): void
    {
        $looks = self::looks(static function (): void {
            sleep(20);
        }, seconds: 3);

        self::assertTrue(array_first($looks));
        self::assertFalse(array_last($looks));
    }

    /**
     * The worker of this test is dead after two seconds without a move.
     *
     * @param Closure(Heartbeat): void $work
     * @return list<bool> whether it was alive, during these seconds
     */
    private static function looks(Closure $work, int $seconds): array
    {
        Reader::ofTheLogs();
        $signals = new WorkerSignals();
        $group = self::group($signals, $work);
        $looks = new SplQueue();
        $end = hrtime(true) + $seconds * 1_000_000_000;

        $group->run(static function () use ($group, $signals, $looks, $end): void {
            usleep(5_000);
            $looks->enqueue($group->isAlive());
            self::stopWhen(hrtime(true) > $end, $signals);
        }, MemoryLimit::of('256MB'));

        return array_values(iterator_to_array($looks));
    }

    public function testSaysItsMemoryLimit(): void
    {
        $lines = self::linesUntil(1, self::waitForTheOrder(...));

        self::assertSame(268_435_456, $lines[0]['memory_limit_bytes'] ?? null);
    }

    /**
     * @param Closure(Heartbeat): void $work
     * @return list<mixed> the events of the logs
     */
    private static function runUntil(int $starts, Closure $work): array
    {
        return array_column(self::linesUntil($starts, $work), 'event.name');
    }

    /**
     * @param Closure(Heartbeat): void $work
     * @return list<array<mixed>> the logs
     */
    private static function linesUntil(int $starts, Closure $work): array
    {
        $logs = Reader::ofTheLogs();
        $signals = new WorkerSignals();

        self::group($signals, $work)->run(static function () use ($starts, $signals): void {
            usleep(5_000);
            self::stopWhen(self::started() >= $starts, $signals);
        }, MemoryLimit::of('256MB'));

        return $logs->lines();
    }

    private static function stopWhen(bool $isTime, WorkerSignals $signals): void
    {
        if ($isTime && !$signals->isStopping) {
            posix_kill(posix_getpid(), SIGTERM);
        }
    }

    /** @param Closure(Heartbeat): void $work */
    private static function group(WorkerSignals $signals, Closure $work): WorkerGroup
    {
        $counted = static fn(Heartbeat $heartbeat) => Children::workThenDie(
            static function () use ($work, $heartbeat): void {
                file_put_contents(self::$starts, '.', FILE_APPEND | LOCK_EX);
                $work($heartbeat);
            },
        );

        return new WorkerGroup(self::$starts, 4, $signals, $counted, secondsToStop: 2, secondsOfSilence: 2);
    }

    /** The system creates this file once, even when all the places ask for it together. */
    private static function isFirst(): bool
    {
        return posix_mkfifo(self::$starts . '-first', 0o600);
    }

    private static function started(): int
    {
        return strlen((string) file_get_contents(self::$starts));
    }

    private static function waitForTheOrder(Heartbeat $heartbeat): void
    {
        $signals = new WorkerSignals();
        $signals->listen();
        $heartbeat->promise(60_000);

        while (!$signals->isStopping) {
            usleep(5_000);
        }
    }
}

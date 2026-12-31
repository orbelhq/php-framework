<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Closure;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Worker\ChildProcess;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use RuntimeException;

/** Processes that a test starts: they end at once, before PHPUnit sees the end of a test there. */
final readonly class Children
{
    /** @param Closure(): mixed $work */
    public static function start(Closure $work): ChildProcess
    {
        return ChildProcess::start(static fn() => self::workThenDie($work));
    }

    /** @param Closure(): mixed $work */
    public static function workThenDie(Closure $work): void
    {
        $work();
        posix_kill(posix_getpid(), SIGKILL);
    }

    /** After a test that listened to the system: the next one hears it as usual. */
    public static function leaveTheSignals(): void
    {
        foreach ([...WorkerSignals::ORDERS_TO_STOP, SIGALRM] as $signal) {
            pcntl_signal($signal, SIG_DFL);
        }
    }

    /** @return int the process that stops this program once this query finds nothing */
    public static function stopWhenEmpty(TestDatabase $database, string $sql): int
    {
        $process = pcntl_fork();

        if ($process === 0) {
            $rows = Statement::of($sql, []);
            $own = $database->again()->connection;

            for ($look = 0; $look < 1_000 && $own->rows($rows) !== []; ++$look) {
                usleep(10_000);
            }

            posix_kill(posix_getppid(), SIGTERM);
            posix_kill(posix_getpid(), SIGKILL);
        }

        return $process;
    }

    public static function waitForEnd(ChildProcess $process): void
    {
        self::waitUntil(static function () use ($process): bool {
            $process->look();

            return $process->hasEnded;
        });
    }

    /** @param Closure(): bool $isDone */
    public static function waitUntil(Closure $isDone): void
    {
        $end = hrtime(true) + 10_000_000_000;

        while (!$isDone()) {
            usleep(5_000);

            if (hrtime(true) > $end) {
                throw new RuntimeException('It takes too long.');
            }
        }
    }
}

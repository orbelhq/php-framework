<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Closure;
use Orbel\Jobs\ChildProcess;
use Orbel\Jobs\WorkerSignals;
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

<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use Closure;
use Throwable;

/**
 * Listens to the system: it asks a worker to stop, and says when a job lasts too long.
 *
 * @internal
 */
final class WorkerSignals
{
    /** The last two come from a terminal that closes, or that asks a program to leave at once. */
    public const array ORDERS_TO_STOP = [SIGTERM, SIGINT, SIGHUP, SIGQUIT];

    /** The program has 25 seconds to stop (F19): the last ones interrupt again, then give the job back. */
    private const int SECONDS_TO_FINISH = 23;

    /** The code of a project can catch the first interruption by mistake. */
    private const int SECONDS_BEFORE_ANOTHER_INTERRUPTION = 1;

    public private(set) bool $isStopping = false;

    private bool $isWorking = false;

    private bool $isInterruptible = false;

    private int $timeout = 0;

    private JobInterrupted|JobTimedOut|null $interruption = null;

    public function listen(): void
    {
        pcntl_async_signals(true);
        array_map(fn(int $order): bool => pcntl_signal($order, $this->stop(...)), self::ORDERS_TO_STOP);
    }

    /** It ends early at the order to stop. */
    public function pause(int $microseconds): void
    {
        if (!$this->isStopping) {
            usleep($microseconds);
        }
    }

    /**
     * Counts the time of this work. Only its part in `interruptible()` stops before the end.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     * @throws JobInterrupted also when the order to stop came before
     * @throws JobTimedOut
     */
    public function within(int $seconds, Closure $work): mixed
    {
        try {
            [$this->interruption, $this->timeout, $this->isWorking] = [null, $seconds, true];
            pcntl_async_signals(true);
            pcntl_signal(SIGALRM, $this->interrupt(...));
            pcntl_alarm($seconds);

            return $this->isStopping ? throw self::stopped() : $work();
        } finally {
            $this->isWorking = false;
            pcntl_alarm(0);
        }
    }

    /**
     * An interruption anywhere else could leave a transaction half closed. It is said even when the work hides it.
     *
     * @param Closure(): void $work
     * @throws JobTimedOut
     * @throws JobInterrupted
     */
    public function interruptible(Closure $work): void
    {
        $this->refuseInterruption();

        try {
            $this->isInterruptible = true;
            $work();
        } catch (Throwable $error) {
            throw $this->interruption ?? $error;
        } finally {
            $this->isInterruptible = false;
        }

        $this->refuseInterruption();
    }

    private function refuseInterruption(): void
    {
        if ($this->interruption !== null) {
            throw $this->interruption;
        }
    }

    /** What the system asks, or another part of this program that cannot go on. */
    public function stop(): void
    {
        $isAlreadyStopping = $this->isStopping;
        $this->isStopping = true;

        if ($isAlreadyStopping || !$this->isWorking) {
            return;
        }

        // The job keeps its own limit when it comes first: no alarm means that it comes now.
        $left = pcntl_alarm(self::SECONDS_TO_FINISH);
        pcntl_alarm(max(1, min($left, self::SECONDS_TO_FINISH)));
    }

    private function interrupt(): void
    {
        if (!$this->isWorking) {
            return;
        }

        $this->interruption ??= $this->isStopping
            ? self::stopped()
            : new JobTimedOut(
                "The job lasted more than {$this->timeout} seconds. Give it more with ->timeout(…) (F12).",
            );

        if ($this->isInterruptible) {
            pcntl_alarm(self::SECONDS_BEFORE_ANOTHER_INTERRUPTION);

            throw $this->interruption;
        }
    }

    private static function stopped(): JobInterrupted
    {
        return new JobInterrupted('The worker stops before the end of this job.');
    }
}

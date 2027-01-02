<?php

declare(strict_types=1);

namespace Orbel\Console\Process;

use Closure;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Worker\ChildProcess;
use RuntimeException;

/**
 * The server next to the worker of the same program (F21): when one stops, the other one does too.
 *
 * A system that kills the program without an order must also kill what it started, as a container does.
 *
 * @internal
 */
final class ServerProcess
{
    private const int MICROSECONDS_BETWEEN_TWO_LOOKS = 50_000;

    /**
     * The server needs 60: 5 of `SHUTDOWN_DELAY`, then 25 of `grace_period` and 30 of `write_idle` in the Caddyfile.
     * A container has 65, and must not be killed first.
     */
    private const int SECONDS_TO_STOP = 63;

    /** The time of `hrtime()` when it is killed, 0 as long as nobody asked it to stop. */
    private int $limit = 0;

    private bool $hasStoppedAlone = false;

    private function __construct(
        private readonly ChildProcess $process,
        private readonly WorkerSignals $signals,
        private readonly int $secondsToStop,
    ) {}

    /**
     * An order to stop during this start waits, so neither of the two programs loses it.
     *
     * @param Closure(): void $serve becomes the server
     */
    public static function start(
        Closure $serve,
        WorkerSignals $signals,
        int $secondsToStop = self::SECONDS_TO_STOP,
    ): self {
        $signals->listen();
        pcntl_sigprocmask(SIG_BLOCK, WorkerSignals::ORDERS_TO_STOP);
        $process = ChildProcess::start(static fn() => self::become($serve));
        pcntl_sigprocmask(SIG_UNBLOCK, WorkerSignals::ORDERS_TO_STOP);

        return new self($process, $signals, $secondsToStop);
    }

    /**
     * The server hears the system by itself.
     *
     * @param Closure(): void $serve
     */
    public static function become(Closure $serve): void
    {
        array_map(static fn(int $order): bool => pcntl_signal($order, SIG_DFL), WorkerSignals::ORDERS_TO_STOP);
        pcntl_sigprocmask(SIG_UNBLOCK, WorkerSignals::ORDERS_TO_STOP);
        $serve();
    }

    /** Passes on the order to stop, and gives it to the worker when the server is no longer there. */
    public function look(): void
    {
        $this->process->look();

        if ($this->process->hasEnded) {
            $this->hasStoppedAlone = $this->hasStoppedAlone || !$this->signals->isStopping;
            $this->signals->stop();
        } elseif ($this->signals->isStopping) {
            $this->stop();
        }
    }

    private function stop(): void
    {
        if ($this->limit === 0) {
            $this->limit = hrtime(true) + $this->secondsToStop * 1_000_000_000;
            $this->process->signal(SIGTERM);
        } elseif (hrtime(true) > $this->limit) {
            $this->process->signal(SIGKILL);
        }
    }

    /** The server finishes its requests first. */
    public function waitForEnd(): void
    {
        while (!$this->process->hasEnded) {
            usleep(self::MICROSECONDS_BETWEEN_TWO_LOOKS);
            $this->look();
        }

        if ($this->hasStoppedAlone) {
            throw new RuntimeException('The server stopped by itself. The lines above say why.');
        }
    }
}

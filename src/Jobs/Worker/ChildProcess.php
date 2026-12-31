<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Closure;
use Orbel\Observability\Log;
use RuntimeException;
use Throwable;

/**
 * A copy of this program that does one thing, then ends.
 *
 * @internal
 */
final class ChildProcess
{
    private function __construct(public readonly int $id, public private(set) bool $hasEnded) {}

    /**
     * No connection may be open: the two programs would share it.
     *
     * @param Closure(): void $work
     */
    public static function start(Closure $work): self
    {
        $id = pcntl_fork();

        return $id === -1 ? self::refused() : self::started($id, $work);
    }

    /**
     * @param int $id 0 in the new process
     * @param Closure(): void $work
     */
    private static function started(int $id, Closure $work): self
    {
        // Both say it: nobody knows which one goes on first.
        posix_setpgid($id, 0);

        return $id === 0 ? exit(self::work($work)) : new self($id, hasEnded: false);
    }

    /** @return self one that has ended already, so the caller tries again as after any other end */
    public static function refused(): self
    {
        Log::exception(new RuntimeException('The system refuses another process.'));

        return new self(0, hasEnded: true);
    }

    /**
     * @param Closure(): void $work
     * @return int the exit code
     */
    public static function work(Closure $work): int
    {
        try {
            $work();

            return 0;
        } catch (Throwable $error) {
            Log::exception($error);

            return 1;
        } finally {
            Log::stop();
        }
    }

    /** Without it, the system keeps the process that ended. */
    public function look(): void
    {
        if ($this->hasEnded || pcntl_waitpid($this->id, $status, WNOHANG) === 0) {
            return;
        }

        $this->hasEnded = true;

        // The programs that it started would keep its files, and their locks.
        if (is_int($status) && pcntl_wifsignaled($status)) {
            posix_kill(-$this->id, SIGKILL);
        }
    }

    public function signal(int $signal): void
    {
        // The number of a process that ended can belong to another one.
        if (!$this->hasEnded) {
            posix_kill($this->id, $signal);
        }
    }
}

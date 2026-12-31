<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Closure;

/**
 * One process of the worker, that does one job at a time.
 *
 * @internal
 */
final class Place
{
    private const int SECONDS_TO_START = 60;

    /** The time of `hrtime()` when it is late. */
    private int $limit;

    private bool $isAskedToStop = false;

    public private(set) bool $isReady = false;

    private function __construct(private readonly string $file, private readonly ChildProcess $process)
    {
        $this->limit = hrtime(true) + self::SECONDS_TO_START * 1_000_000_000;
    }

    /** @param Closure(Heartbeat): void $work */
    public static function open(string $file, Closure $work): self
    {
        file_put_contents($file, '');
        $heartbeat = new Heartbeat($file, posix_getpid());

        return new self($file, ChildProcess::start(static fn() => $work($heartbeat)));
    }

    public function processId(): int
    {
        return $this->process->id;
    }

    public function look(): void
    {
        $this->process->look();
        // The file is empty for an instant, each time that the other process writes it.
        $promised = (int) file_get_contents($this->file);

        if ($promised !== 0) {
            [$this->limit, $this->isReady] = [$promised, true];
        }
    }

    public function isEmpty(): bool
    {
        return $this->process->hasEnded;
    }

    public function isLate(): bool
    {
        return hrtime(true) > $this->limit;
    }

    /** Before it is ready, the order would be lost. */
    public function stop(): void
    {
        if ($this->isReady && !$this->isAskedToStop) {
            $this->isAskedToStop = true;
            $this->process->signal(SIGTERM);
        }
    }

    public function kill(): void
    {
        $this->process->signal(SIGKILL);
    }
}

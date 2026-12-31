<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

/**
 * Says until when a place of the worker can stay silent, in a file that the main process reads.
 *
 * @internal
 */
final readonly class Heartbeat
{
    public function __construct(private string $file, private int $parent) {}

    public function promise(int $milliseconds): void
    {
        file_put_contents($this->file, (string) (hrtime(true) + $milliseconds * 1_000_000));
    }

    /** Without the main process, nobody passes on the order to stop. */
    public function isHeard(): bool
    {
        return posix_getppid() === $this->parent;
    }
}

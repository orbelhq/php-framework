<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use Orbel\Files\FileStoreUnavailable;

/**
 * How long S3 moves no byte. curl measures a mean speed, and notices a stop much later.
 *
 * @internal
 */
final class Silence
{
    public const int MOST_SECONDS = 10;

    /** @param int $start as `hrtime()` says it */
    public function __construct(private int $bytes, private int $start, private readonly int $mostSeconds) {}

    /**
     * @param int $bytes all those that moved until now
     * @param int $now as `hrtime()` says it
     */
    public function refuseWhenTooLong(int $bytes, int $now): void
    {
        if ($bytes !== $this->bytes) {
            [$this->bytes, $this->start] = [$bytes, $now];
        }

        if ($now - $this->start >= $this->mostSeconds * 1_000_000_000) {
            throw new FileStoreUnavailable("S3 moved no byte for {$this->mostSeconds} seconds.");
        }
    }
}

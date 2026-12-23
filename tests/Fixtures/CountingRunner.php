<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\ProcessRunner;
use Override;

/**
 * Counts the commands captured by the runner it wraps.
 */
final class CountingRunner implements ProcessRunner
{
    public int $captures = 0;

    public function __construct(private readonly ProcessRunner $runner) {}

    #[Override]
    public function capture(array $command): array
    {
        $this->captures++;

        return $this->runner->capture($command);
    }

    #[Override]
    public function stream(array $command): int
    {
        return $this->runner->stream($command);
    }
}

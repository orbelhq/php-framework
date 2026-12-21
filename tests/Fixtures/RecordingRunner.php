<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use LogicException;
use Orbel\Console\ProcessRunner;
use Override;

/**
 * Records the commands to stream instead of running them, for a command that would start a server and wait.
 */
final class RecordingRunner implements ProcessRunner
{
    /** @var list<list<string>> each command given to `stream()` */
    public array $streamed = [];

    #[Override]
    public function capture(array $command): array
    {
        throw new LogicException('Only stream() is recorded.');
    }

    #[Override]
    public function stream(array $command): int
    {
        $this->streamed[] = $command;

        return 0;
    }
}

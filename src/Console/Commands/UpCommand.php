<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ProcessRunner;

final readonly class UpCommand implements Command
{
    public function __construct(private ProcessRunner $runner) {}

    public function name(): string
    {
        return 'up';
    }

    public function description(): string
    {
        return 'Start the API and its documentation with Docker (docker compose up)';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        return $this->runner->stream(['docker', 'compose', 'up', ...$arguments->positional]);
    }
}

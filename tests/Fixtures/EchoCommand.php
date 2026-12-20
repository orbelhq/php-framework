<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;

final readonly class EchoCommand implements Command
{
    public function __construct(private string $basePath) {}

    public function name(): string
    {
        return 'echo';
    }

    public function description(): string
    {
        return 'Print the arguments';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $output->line(basename($this->basePath) . ': ' . implode(' ', $arguments->positional));

        return 0;
    }
}

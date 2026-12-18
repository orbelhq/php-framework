<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;

final readonly class HelloCommand implements Command
{
    public function __construct(private string $basePath) {}

    public function name(): string
    {
        return 'hello';
    }

    public function description(): string
    {
        return 'Say hello';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $output->line('Hello from ' . $this->basePath);

        return 0;
    }
}

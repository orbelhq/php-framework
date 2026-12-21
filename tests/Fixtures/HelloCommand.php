<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;

final readonly class HelloCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'hello';
    }

    #[Override]
    public function description(): string
    {
        return 'Say hello';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $output->line('Hello from ' . $this->basePath);

        return 0;
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;

final readonly class EchoCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'echo';
    }

    #[Override]
    public function description(): string
    {
        return 'Print the arguments';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $output->line(basename($this->basePath) . ': ' . implode(' ', $arguments->positional));

        return 0;
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;

/**
 * A command of two words, the first of which is the name of another one.
 */
final readonly class EchoTwiceCommand implements Command
{
    #[Override]
    public function name(): string
    {
        return 'echo twice';
    }

    #[Override]
    public function description(): string
    {
        return 'Print the arguments twice';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $output->line(str_repeat($arguments->first() ?? '', 2));

        return 0;
    }
}

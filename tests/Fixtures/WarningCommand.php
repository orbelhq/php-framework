<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;

/**
 * A command whose code raises a PHP warning, such as a key read that is not there.
 */
final readonly class WarningCommand implements Command
{
    #[Override]
    public function name(): string
    {
        return 'warn';
    }

    #[Override]
    public function description(): string
    {
        return 'Raise a warning';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        trigger_error('Undefined array key "name"', E_USER_WARNING);
        $output->line('Never printed');

        return 0;
    }
}

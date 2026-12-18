<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * One `orbel` command. Every command accepts `--json` and then prints a single JSON document.
 */
interface Command
{
    public function name(): string;

    public function description(): string;

    public function run(Arguments $arguments, Output $output): int;
}

<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * One command of `orbel`. With `--json`, it prints a single JSON document. A project or a package adds its own by
 * listing the class in its `composer.json`, under `extra.orbel.commands`.
 */
interface Command
{
    /**
     * Its words: `migrate`, `make resource`.
     */
    public function name(): string;

    public function description(): string;

    /**
     * @return int the exit code, 0 when it did its work
     */
    public function run(Arguments $arguments, Output $output): int;
}

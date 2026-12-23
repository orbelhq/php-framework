<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * One command of `orbel`. With `--json`, it prints a single JSON document.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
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

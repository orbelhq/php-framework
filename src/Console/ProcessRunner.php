<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * Runs an external command from the project folder, such as the tools of `orbel check` or the server of
 * `orbel serve`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
interface ProcessRunner
{
    /**
     * Runs the command and captures its output.
     *
     * @param list<string> $command
     *
     * @return array{exit_code: int, output: string}
     */
    public function capture(array $command): array;

    /**
     * Runs the command with its output streamed to the terminal.
     *
     * @param list<string> $command
     */
    public function stream(array $command): int;
}

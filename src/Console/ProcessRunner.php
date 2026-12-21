<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * Runs an external command from the project folder.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ProcessRunner
{
    public function __construct(public string $basePath) {}

    /**
     * Runs the command and captures its output.
     *
     * @param list<string> $command
     *
     * @return array{exit_code: int, output: string}
     */
    public function capture(array $command): array
    {
        $output = [];
        $exitCode = 0;
        exec($this->shell($command) . ' 2>&1', $output, $exitCode);

        return ['exit_code' => $exitCode, 'output' => implode("\n", $output)];
    }

    /**
     * Runs the command with its output streamed to the terminal.
     *
     * @param list<string> $command
     */
    public function stream(array $command): int
    {
        $exitCode = 0;
        passthru($this->shell($command), $exitCode);

        return $exitCode;
    }

    /**
     * The shell line that runs the command from the project folder, each argument quoted.
     *
     * @param list<string> $command
     */
    private function shell(array $command): string
    {
        $line = implode(' ', array_map(escapeshellarg(...), $command));

        return 'cd ' . escapeshellarg($this->basePath) . ' && ' . $line;
    }
}

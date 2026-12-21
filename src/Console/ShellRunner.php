<?php

declare(strict_types=1);

namespace Orbel\Console;

use Override;

/**
 * Runs an external command through the shell, from the project folder.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ShellRunner implements ProcessRunner
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function capture(array $command): array
    {
        exec($this->shell($command) . ' 2>&1', $output, $exitCode);

        return ['exit_code' => $exitCode, 'output' => implode("\n", $output)];
    }

    #[Override]
    public function stream(array $command): int
    {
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

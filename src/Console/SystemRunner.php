<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Override;

/**
 * Runs an external command from the project folder, without a shell: each argument reaches the program as it is.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class SystemRunner implements ProcessRunner
{
    public function __construct(private string $basePath) {}

    /**
     * The output and the errors go to one temporary file: read after the end, they keep their order, and the
     * program never waits on a full pipe.
     *
     * @throws FilesystemException when the program cannot be started or its output cannot be read
     */
    #[Override]
    public function capture(array $command): array
    {
        $output = Files::attempt(static fn(): mixed => tmpfile(), 'create the output file of a command');

        try {
            $exitCode = proc_close($this->start($command, [1 => $output, 2 => $output])[0]);
            rewind($output);
            $read = static fn(): string|false => stream_get_contents($output);
            $text = Files::attempt($read, 'read the output of a command');

            return ['exit_code' => $exitCode, 'output' => rtrim($text)];
        } finally {
            fclose($output);
        }
    }

    /**
     * @throws FilesystemException when the program cannot be started
     */
    #[Override]
    public function stream(array $command): int
    {
        [$process, $pipes] = $this->start($command, [1 => ['pipe', 'w']]);
        fpassthru($pipes[1]);

        return proc_close($process);
    }

    /**
     * Starts the program in the project folder.
     *
     * @param list<string> $command
     * @param array<int, list<string>|resource> $descriptors
     *
     * @return array{resource, array<int, resource>} the process and its pipes
     *
     * @throws FilesystemException when it cannot be started
     */
    private function start(array $command, array $descriptors): array
    {
        $pipes = [];
        $process = Files::attempt(
            function () use ($command, $descriptors, &$pipes): mixed {
                return proc_open($command, $descriptors, $pipes, $this->basePath);
            },
            sprintf('run "%s"', $command[0] ?? ''),
        );

        return [$process, $pipes];
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Console;

use ErrorException;
use Orbel\Filesystem\FilesystemException;
use Orbel\Foundation\PhpErrors;
use Orbel\Foundation\Version;
use Throwable;

/**
 * Runs `orbel <words>` with the command that has these words, or lists the commands.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Kernel
{
    /** @var array<string, Command> the commands, by their words */
    private array $commands;

    /**
     * @param list<Command> $commands
     */
    public function __construct(array $commands, private Output $output = new Output())
    {
        $names = array_map(static fn(Command $command): string => $command->name(), $commands);
        $this->commands = array_combine($names, $commands);
    }

    public static function of(string $basePath): self
    {
        return new self([...CommandList::of($basePath), ...PackageCommands::of($basePath)]);
    }

    /**
     * @param list<string> $argv the full command line, the name of the script first
     *
     * @return int the exit code
     */
    public function run(array $argv): int
    {
        $words = array_slice($argv, 1);

        foreach ([2, 1] as $length) {
            $command = $this->commands[implode(' ', array_slice($words, 0, $length))] ?? null;

            if ($command !== null) {
                return $this->runCommand($command, Arguments::parse(array_slice($words, $length)));
            }
        }

        return $this->list(Arguments::parse($words));
    }

    private function runCommand(Command $command, Arguments $arguments): int
    {
        try {
            return PhpErrors::ofCommands()->during(fn(): int => $command->run($arguments, $this->output));
        } catch (Throwable $error) {
            return $this->fail($arguments, $error);
        }
    }

    /**
     * Prints the error of a command, unless the output is closed, as when it is piped to `head`: the exit code
     * then says it alone.
     */
    private function fail(Arguments $arguments, Throwable $error): int
    {
        // No log keeps the place of a warning of PHP.
        $place = sprintf(' in %s:%d', $error->getFile(), $error->getLine());
        $message = $error->getMessage() . ($error instanceof ErrorException ? $place : '');

        try {
            $this->output->result($arguments, ['error' => $message], 'Error: ' . $message);
        } catch (FilesystemException) {
            return 1;
        }

        return 1;
    }

    /**
     * Lists the commands: `orbel`, `orbel list`, or after unknown words, which fail.
     */
    private function list(Arguments $arguments): int
    {
        $unknown = implode(' ', $arguments->positional);
        $error = in_array($unknown, ['', 'list'], true) ? null : sprintf('Unknown command "%s".', $unknown);

        if ($arguments->json()) {
            $describe = static fn(Command $command): array => [
                'name' => $command->name(),
                'description' => $command->description(),
            ];
            $commands = array_map($describe, array_values($this->commands));
            $this->output->json(['version' => Version::ofCore(), 'commands' => $commands, 'error' => $error]);
        } else {
            $this->printList($error);
        }

        return $error === null ? 0 : 1;
    }

    private function printList(?string $error): void
    {
        if ($error !== null) {
            $this->output->line($error);
        }

        $row = static fn(Command $command): array => ['  ' . $command->name(), $command->description()];
        $this->output->line('Orbel ' . Version::ofCore());
        $this->output->table(array_map($row, array_values($this->commands)));
    }
}

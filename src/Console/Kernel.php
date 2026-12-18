<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
use Throwable;

/**
 * Dispatches `orbel <command>` to the matching command.
 */
final readonly class Kernel
{
    /** @var array<string, Command> */
    private array $commands;

    /**
     * @param list<Command> $commands
     */
    public function __construct(array $commands, private Output $output = new Output())
    {
        $indexed = [];

        foreach ($commands as $command) {
            $indexed[$command->name()] = $command;
        }
        $this->commands = $indexed;
    }

    public static function default(string $basePath): self
    {
        $runner = new ProcessRunner($basePath);

        return new self([
            new Commands\NewCommand($runner),
            new Commands\UpCommand($runner),
            new Commands\CheckCommand($runner),
            new Commands\RoutesCommand(new AppLoader($basePath)),
        ]);
    }

    /**
     * @param list<string> $argv the full argv, script name first
     */
    public function run(array $argv): int
    {
        $name = $argv[1] ?? 'list';
        $isOption = str_starts_with($name, '--');
        $arguments = Arguments::parse(array_slice($argv, $isOption ? 1 : 2));
        $name = $isOption ? 'list' : $name;
        $command = $this->commands[$name] ?? null;

        if ($command === null) {
            return $this->list($name === 'list' ? null : $name, $arguments);
        }

        try {
            return $command->run($arguments, $this->output);
        } catch (Throwable $error) {
            $arguments->json() ? $this->output->json(['error' => $error->getMessage()]) : $this->output->line('Error: ' . $error->getMessage());

            return 1;
        }
    }

    private function list(?string $unknown, Arguments $arguments): int
    {
        $commands = array_map(static fn(Command $command): array => ['name' => $command->name(), 'description' => $command->description()], array_values($this->commands));

        if ($arguments->json()) {
            $this->output->json(['version' => Application::VERSION, 'commands' => $commands, 'error' => $unknown === null ? null : 'Unknown command ' . $unknown]);

            return $unknown === null ? 0 : 1;
        }

        if ($unknown !== null) {
            $this->output->line(sprintf('Unknown command "%s".', $unknown));
        }

        $this->output->line('Orbel ' . Application::VERSION);
        $this->output->table(array_map(static fn(array $command): array => ['  ' . $command['name'], $command['description']], $commands));

        return $unknown === null ? 0 : 1;
    }
}

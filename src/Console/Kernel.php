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

    public static function default(string $basePath, Output $output = new Output()): self
    {
        $runner = new ProcessRunner($basePath);

        return new self([
            new Commands\NewCommand($runner),
            new Commands\ServeCommand($runner),
            new Commands\UpCommand($runner),
            new Commands\CheckCommand($runner),
            new Commands\RoutesCommand(new AppLoader($basePath)),
            new Commands\MigrateCommand($basePath),
            new Commands\CacheClearCommand($basePath),
            new Commands\OpenApiCommand(new AppLoader($basePath)),
            new Commands\MakeResourceCommand($basePath),
            ...self::packageCommands($basePath),
        ], $output);
    }

    /**
     * Commands that installed packages declare in their composer.json, under `extra.orbel.commands`.
     * Each one is built with the project path.
     *
     * @return list<Command>
     */
    private static function packageCommands(string $basePath): array
    {
        $file = $basePath . '/vendor/composer/installed.json';
        $installed = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $packages = is_array($installed) && is_array($installed['packages'] ?? null) ? $installed['packages'] : [];
        $commands = [];

        foreach ($packages as $package) {
            foreach (self::declaredCommands($package) as $class) {
                if (is_string($class) && is_a($class, Command::class, true)) {
                    $commands[] = new $class($basePath);
                }
            }
        }

        return $commands;
    }

    /**
     * @return array<mixed>
     */
    private static function declaredCommands(mixed $package): array
    {
        $extra = is_array($package) && is_array($package['extra'] ?? null) ? $package['extra'] : [];
        $orbel = is_array($extra['orbel'] ?? null) ? $extra['orbel'] : [];

        return is_array($orbel['commands'] ?? null) ? $orbel['commands'] : [];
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

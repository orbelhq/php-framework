<?php

declare(strict_types=1);

namespace Orbel\Console;

use ErrorException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
use Orbel\Foundation\PhpErrors;
use Throwable;

/**
 * Dispatches `orbel <command>` to the matching command.
 */
final readonly class Kernel
{
    /** The kinds of `orbel make:*` built from a stub. */
    private const array MAKE = ['controller', 'middleware', 'command', 'test'];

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
        return new self([...self::builtIn($basePath), ...self::packageCommands($basePath)], $output);
    }

    /**
     * The commands of Orbel, in the order of `orbel list`.
     *
     * @return list<Command>
     */
    private static function builtIn(string $basePath): array
    {
        $runner = new SystemRunner($basePath);
        $tools = self::tools($basePath, $runner);

        return [
            ...self::processCommands($runner),
            new Commands\AboutCommand($basePath),
            $tools['check'],
            $tools['routes'],
            ...self::projectCommands($basePath),
            $tools['openapi'],
            ...self::makeCommands($basePath),
            new Commands\McpCommand($tools),
        ];
    }

    /**
     * The commands that `orbel mcp` serves as tools, by tool name.
     *
     * @return array{routes: Command, openapi: Command, check: Command}
     */
    private static function tools(string $basePath, SystemRunner $runner): array
    {
        return [
            'routes' => new Commands\RoutesCommand(new AppLoader($basePath)),
            'openapi' => new Commands\OpenApiCommand(new AppLoader($basePath)),
            'check' => new Commands\CheckCommand(
                $runner,
                new Bypasses($basePath, new PhpstanSettings($basePath, $runner)),
            ),
        ];
    }

    /**
     * @return list<Command>
     */
    private static function processCommands(SystemRunner $runner): array
    {
        return [
            new Commands\ServeCommand($runner),
            new Commands\ComposeCommand($runner, 'up'),
            new Commands\ComposeCommand($runner, 'down'),
            new Commands\ComposeCommand($runner, 'logs'),
        ];
    }

    /**
     * @return list<Command>
     */
    private static function projectCommands(string $basePath): array
    {
        return [
            new Commands\VersionNewCommand($basePath),
            new Commands\VersionDeprecateCommand($basePath),
            new Commands\MigrateCommand($basePath),
            new Commands\MigrateStatusCommand($basePath),
            new Commands\DbSeedCommand($basePath),
            new Commands\CacheClearCommand($basePath),
            new Commands\CachePruneCommand($basePath),
        ];
    }

    /**
     * @return list<Command>
     */
    private static function makeCommands(string $basePath): array
    {
        return [
            new Commands\MakeResourceCommand($basePath),
            new Commands\MakeApiCommand($basePath),
            ...array_map(static fn(string $kind): Command => new Commands\MakeCommand($basePath, $kind), self::MAKE),
            new Commands\MakeMigrationCommand($basePath),
            new Commands\AiInstallCommand($basePath),
        ];
    }

    /**
     * Commands that the project and its installed packages declare in their composer.json, under
     * `extra.orbel.commands`. Each one is built with the project path.
     *
     * @return list<Command>
     */
    private static function packageCommands(string $basePath): array
    {
        $installed = self::readJson($basePath . '/vendor/composer/installed.json');
        $packages = [...self::entry($installed, 'packages'), self::readJson($basePath . '/composer.json')];
        $classes = array_merge(...array_map(self::declaredCommands(...), array_values($packages)));
        $commands = array_map(static fn(mixed $class): ?Command => self::command($class, $basePath), $classes);

        return array_values(array_filter($commands, static fn(?Command $command): bool => $command !== null));
    }

    /**
     * @return array<mixed>
     */
    private static function readJson(string $file): array
    {
        $contents = Files::read($file);
        $decoded = $contents === null ? null : json_decode($contents, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return list<mixed>
     */
    private static function declaredCommands(mixed $package): array
    {
        return array_values(self::entry(self::entry(self::entry($package, 'extra'), 'orbel'), 'commands'));
    }

    /**
     * The array at the key of a JSON object, empty when there is none.
     *
     * @return array<mixed>
     */
    private static function entry(mixed $object, string $key): array
    {
        return self::arrayOf(is_array($object) ? $object[$key] ?? null : null);
    }

    /**
     * @return array<mixed>
     */
    private static function arrayOf(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * The command of a class that a package declares, null when the class is not a command.
     */
    private static function command(mixed $class, string $basePath): ?Command
    {
        return is_string($class) && is_a($class, Command::class, true) ? new $class($basePath) : null;
    }

    /**
     * @param list<string> $argv the full argv, script name first
     */
    public function run(array $argv): int
    {
        $name = $argv[1] ?? 'list';

        return str_starts_with($name, '--')
            ? $this->runNamed('list', Arguments::parse(array_slice($argv, 1)))
            : $this->runNamed($name, Arguments::parse(array_slice($argv, 2)));
    }

    private function runNamed(string $name, Arguments $arguments): int
    {
        $command = $this->commands[$name] ?? null;

        return $command === null ? $this->list($name, $arguments) : $this->runCommand($command, $arguments);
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
        $message = self::message($error);

        try {
            $this->output->result($arguments, ['error' => $message], 'Error: ' . $message);
        } catch (FilesystemException) {
            return 1;
        }

        return 1;
    }

    /**
     * The message of the error, with its place for a PHP warning or notice: no log of a command keeps it.
     */
    private static function message(Throwable $error): string
    {
        $place = sprintf(' in %s:%d', $error->getFile(), $error->getLine());

        return $error->getMessage() . ($error instanceof ErrorException ? $place : '');
    }

    /**
     * Lists the commands: `orbel list`, or after an unknown command, which fails.
     */
    private function list(string $name, Arguments $arguments): int
    {
        $unknown = $name === 'list' ? null : $name;
        $this->printList($unknown, $arguments);

        return $unknown === null ? 0 : 1;
    }

    private function printList(?string $unknown, Arguments $arguments): void
    {
        $commands = array_map(self::described(...), array_values($this->commands));

        if ($arguments->json()) {
            $error = $unknown === null ? null : 'Unknown command ' . $unknown;
            $this->output->json(['version' => Application::VERSION, 'commands' => $commands, 'error' => $error]);

            return;
        }

        $this->printTable($commands, $unknown);
    }

    /**
     * @param list<array{name: string, description: string}> $commands
     */
    private function printTable(array $commands, ?string $unknown): void
    {
        if ($unknown !== null) {
            $this->output->line(sprintf('Unknown command "%s".', $unknown));
        }

        $this->output->line('Orbel ' . Application::VERSION);
        $this->output->table(array_map(
            static fn(array $command): array => ['  ' . $command['name'], $command['description']],
            $commands,
        ));
    }

    /**
     * @return array{name: string, description: string}
     */
    private static function described(Command $command): array
    {
        return ['name' => $command->name(), 'description' => $command->description()];
    }
}

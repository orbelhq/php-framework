<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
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
        $runner = new SystemRunner($basePath);
        $check = new Commands\CheckCommand($runner, new Bypasses($basePath, new PhpstanSettings($basePath, $runner)));
        $routes = new Commands\RoutesCommand(new AppLoader($basePath));
        $openApi = new Commands\OpenApiCommand(new AppLoader($basePath));

        return new self([
            new Commands\ServeCommand($runner),
            new Commands\ComposeCommand($runner, 'up'),
            new Commands\ComposeCommand($runner, 'down'),
            new Commands\ComposeCommand($runner, 'logs'),
            new Commands\AboutCommand($basePath),
            $check,
            $routes,
            new Commands\VersionNewCommand($basePath),
            new Commands\VersionDeprecateCommand($basePath),
            new Commands\MigrateCommand($basePath),
            new Commands\MigrateStatusCommand($basePath),
            new Commands\DbSeedCommand($basePath),
            new Commands\CacheClearCommand($basePath),
            new Commands\CachePruneCommand($basePath),
            $openApi,
            new Commands\MakeResourceCommand($basePath),
            new Commands\MakeApiCommand($basePath),
            ...array_map(static fn(string $kind): Command => new Commands\MakeCommand($basePath, $kind), self::MAKE),
            new Commands\MakeMigrationCommand($basePath),
            new Commands\AiInstallCommand($basePath),
            new Commands\McpCommand(['routes' => $routes, 'openapi' => $openApi, 'check' => $check]),
            ...self::packageCommands($basePath),
        ], $output);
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
        $packages = is_array($installed['packages'] ?? null) ? $installed['packages'] : [];
        $packages[] = self::readJson($basePath . '/composer.json');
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
    private static function readJson(string $file): array
    {
        $contents = Files::read($file);
        $decoded = $contents === null ? null : json_decode($contents, true);

        return is_array($decoded) ? $decoded : [];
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
            return $this->fail($arguments, $error);
        }
    }

    /**
     * Prints the error of a command, unless the output is closed, as when it is piped to `head`: the exit code
     * then says it alone.
     */
    private function fail(Arguments $arguments, Throwable $error): int
    {
        try {
            $this->output->result($arguments, ['error' => $error->getMessage()], 'Error: ' . $error->getMessage());
        } catch (FilesystemException) {
            return 1;
        }

        return 1;
    }

    private function list(?string $unknown, Arguments $arguments): int
    {
        $describe = static fn(Command $command): array => [
            'name' => $command->name(),
            'description' => $command->description(),
        ];
        $commands = array_map($describe, array_values($this->commands));

        if ($arguments->json()) {
            $error = $unknown === null ? null : 'Unknown command ' . $unknown;
            $this->output->json(['version' => Application::VERSION, 'commands' => $commands, 'error' => $error]);

            return $unknown === null ? 0 : 1;
        }

        if ($unknown !== null) {
            $this->output->line(sprintf('Unknown command "%s".', $unknown));
        }

        $this->output->line('Orbel ' . Application::VERSION);
        $this->output->table(array_map(
            static fn(array $command): array => ['  ' . $command['name'], $command['description']],
            $commands,
        ));

        return $unknown === null ? 0 : 1;
    }
}

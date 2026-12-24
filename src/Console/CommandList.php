<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * The commands of `orbel`, in the order that it lists them.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class CommandList
{
    /**
     * @return list<Command>
     */
    public static function of(string $basePath): array
    {
        $tools = self::tools($basePath);

        return [
            ...self::running(new SystemRunner($basePath)),
            new Commands\AboutCommand($basePath),
            ...$tools,
            ...self::writing($basePath),
            new Commands\MigrateCommand($basePath),
            new Commands\MigrateStatusCommand($basePath),
            new Commands\DbResetCommand($basePath),
            new Commands\DbSeedCommand($basePath),
            new Commands\CacheClearCommand($basePath),
            new Commands\CachePruneCommand($basePath),
            new Commands\AiInstallCommand($basePath),
            new Commands\McpCommand($tools),
        ];
    }

    /**
     * Those that run the API.
     *
     * @return list<Command>
     */
    private static function running(SystemRunner $runner): array
    {
        return [
            new Commands\ServeCommand($runner),
            new Commands\ComposeCommand($runner, 'up'),
            new Commands\ComposeCommand($runner, 'down'),
            new Commands\ComposeCommand($runner, 'logs'),
        ];
    }

    /**
     * Those that `orbel mcp` also serves.
     *
     * @return list<Command>
     */
    private static function tools(string $basePath): array
    {
        return [
            self::check($basePath),
            new Commands\RoutesCommand($basePath),
            new Commands\OpenApiCommand($basePath),
        ];
    }

    private static function check(string $basePath): Commands\CheckCommand
    {
        $runner = new SystemRunner($basePath);
        $code = new ProjectCode($basePath);
        $modules = new ModuleMap($runner);
        $bypasses = new Bypasses($code, new ProjectSettings($modules, $code));

        return new Commands\CheckCommand($bypasses, new CheckTools($runner, new PhpstanConfig($code, $modules)));
    }

    /**
     * Those that write code.
     *
     * @return list<Command>
     */
    private static function writing(string $basePath): array
    {
        return [
            new Commands\MakeResourceCommand($basePath),
            new Commands\MakeApiCommand($basePath),
            new Commands\MakeMigrationCommand($basePath),
            new Commands\MakeSeedCommand($basePath),
            new Commands\VersionNewCommand($basePath),
            new Commands\VersionDeprecateCommand($basePath),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\AppLoader;
use Orbel\Routing\Route;
use Override;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RoutesCommand implements Command
{
    public function __construct(private AppLoader $loader) {}

    #[Override]
    public function name(): string
    {
        return 'routes';
    }

    #[Override]
    public function description(): string
    {
        return 'List the routes by version, with their rules and handler';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $routes = array_map(self::describe(...), $this->loader->load()->router->routes);

        if ($arguments->json()) {
            $output->json(['routes' => $routes]);

            return 0;
        }

        $output->table([['METHOD', 'PATH', 'VERSION', 'HANDLER', 'SUMMARY'], ...array_map(self::row(...), $routes)]);

        return 0;
    }

    /**
     * @param array{method: string, path: string, version: ?int, handler: string, summary: string} $route
     *
     * @return list<string>
     */
    private static function row(array $route): array
    {
        $version = (string) ($route['version'] ?? '-');

        return [$route['method'], $route['path'], $version, $route['handler'], $route['summary']];
    }

    /**
     * @return array{
     *     method: string,
     *     path: string,
     *     version: ?int,
     *     handler: string,
     *     summary: string,
     *     rules: array<string, string>,
     *     mcp: bool,
     * }
     */
    private static function describe(Route $route): array
    {
        return [
            'method' => $route->method,
            'path' => $route->path,
            'version' => $route->version,
            'handler' => $route->handlerName,
            'summary' => $route->summary,
            'rules' => $route->rules,
            'mcp' => $route->mcp,
        ];
    }
}

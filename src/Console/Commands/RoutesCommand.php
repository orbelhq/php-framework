<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\Application;
use Orbel\Foundation\Domains;
use Orbel\Routing\Endpoint;
use Orbel\Routing\OpenApi;
use Override;

/**
 * `orbel routes`: lists the routes by version. With `--json`, each one has the JSON Schema of its input.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RoutesCommand implements Command
{
    private const string PENDING = 'Not served, as its version is not open: ';

    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'routes';
    }

    #[Override]
    public function description(): string
    {
        return 'List the routes by version, with their handler';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $app = Application::open($this->basePath);
        $router = $app->router;
        $pending = new Domains($this->basePath)->pending($app);
        $routes = array_map(self::describe(...), $router->endpoints);

        if ($arguments->json()) {
            $inputs = array_map(OpenApi::inputSchema(...), $router->endpoints);
            $withInput = static fn(array $route, array $input): array => $route + ['input' => $input];
            $output->json(['routes' => array_map($withInput, $routes, $inputs), 'pending' => $pending]);

            return 0;
        }

        self::print($output, $routes);
        array_map($output->line(...), preg_filter('/^/', self::PENDING, $pending));

        return 0;
    }

    /**
     * @param list<array<string, string|int|bool|null>> $routes
     */
    private static function print(Output $output, array $routes): void
    {
        $columns = ['method', 'path', 'version', 'handler', 'summary'];
        $texts = static fn(string $name): array => array_map(strval(...), array_column($routes, $name));
        $cells = array_map($texts, $columns);
        $output->table([array_map(strtoupper(...), $columns), ...array_map(null, ...$cells)]);
    }

    /**
     * @return array{method: string, path: string, version: int|null, handler: string, summary: string, tool: bool}
     */
    private static function describe(Endpoint $endpoint): array
    {
        return [
            'method' => $endpoint->route->method,
            'path' => $endpoint->route->path,
            'version' => $endpoint->version,
            'handler' => $endpoint->route->handlerName(),
            'summary' => $endpoint->route->summary,
            'tool' => $endpoint->route->isTool,
        ];
    }
}

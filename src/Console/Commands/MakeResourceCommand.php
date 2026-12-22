<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Console\ActionStubs;
use Orbel\Console\Arguments;
use Orbel\Console\ClassName;
use Orbel\Console\Command;
use Orbel\Console\DomainFiles;
use Orbel\Console\Output;
use Orbel\Data\Plural;
use Orbel\Foundation\AppLoader;
use Orbel\Routing\Route;
use Orbel\Routing\RoutesFiles;
use Override;
use RuntimeException;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeResourceCommand implements Command
{
    /** What to give instead of a name that `orbel check` refuses. */
    private const string NAME_HINT = 'orbel make:resource Product name:string';

    /** What to do with a resource whose name `orbel check` refuses, before it is ejected. */
    private const string EJECT_HINT = 'orbel make:resource Product --eject, after renaming the resource and its table';

    private const array TYPES = ['string' => 'string', 'int' => 'integer', 'float' => 'numeric', 'bool' => 'boolean'];

    private const string NEXT = 'Run orbel check, then complete the test of the routes.';

    private const string NEXT_EJECTED = 'Delete the $router->resource() line: the application starts again once it is '
        . 'gone, and the new routes replace it. Copy them to each other version that declares the resource.';

    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make:resource';
    }

    #[Override]
    public function description(): string
    {
        return 'Create a domain: orbel make:resource Product name:string price:float '
            . '(--eject: from $router->resource())';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $eject = $arguments->has('eject');
        $name = self::modelName($arguments, $eject);
        [$rules, $version] = $eject ? $this->ejected($name) : $this->defined($arguments);
        $domain = new DomainFiles($this->basePath, ActionStubs::ALL);
        $files = $domain->write($name, $rules, self::path($name, $eject), $version);
        $output->files($arguments, 'Written', $files, $eject ? self::NEXT_EJECTED : self::NEXT);

        return 0;
    }

    private static function modelName(Arguments $arguments, bool $eject): string
    {
        return ClassName::of((string) $arguments->first(), $eject ? self::EJECT_HINT : self::NAME_HINT);
    }

    /**
     * The path of the routes: an ejected resource keeps its own, which is its table: `/order_lines` for
     * `$router->resource('order_lines', ...)`.
     */
    private static function path(string $name, bool $eject): string
    {
        return '/' . ($eject ? Plural::table($name) : Plural::route($name));
    }

    /**
     * The last version of the API, whose routes get the new domain; 1 in a project with no routes yet.
     */
    private function lastVersion(): int
    {
        return array_key_last(RoutesFiles::in($this->basePath . '/routes')) ?? 1;
    }

    /**
     * @param list<string> $definitions such as `price:float`
     *
     * @return array<string, string> field => validation rules
     */
    private static function rules(array $definitions): array
    {
        return array_merge([], ...array_map(self::rule(...), $definitions));
    }

    /**
     * @return array<string, string> such as `['price' => 'required|numeric']` for `price:float`
     */
    private static function rule(string $definition): array
    {
        [$field, $type] = array_pad(explode(':', $definition, 2), 2, 'string');
        $rule = self::TYPES[$type] ?? self::invalid($definition);

        return preg_match('/^[a-z][a-z0-9_]*\z/', $field) === 1
            ? [$field => 'required|' . $rule]
            : self::invalid($definition);
    }

    private static function invalid(string $definition): never
    {
        $message = 'Invalid field "%s": use name:string, name:int, name:float or name:bool.';

        throw new InvalidArgumentException(sprintf($message, $definition));
    }

    /**
     * The rules of the fields of the command line, such as `price:float`, in the last version of the API.
     *
     * @return array{array<string, string>, int}
     */
    private function defined(Arguments $arguments): array
    {
        return [self::rules(array_slice($arguments->positional, 1)), $this->lastVersion()];
    }

    /**
     * The rules and the version of the `$router->resource()` that stores the model, such as `products` for
     * `Product`: its routes replace it in that version.
     *
     * @return array{array<string, string>, int}
     */
    private function ejected(string $name): array
    {
        $path = self::path($name, true);
        $routes = new AppLoader($this->basePath)->load()->router->routes;
        $message = sprintf("No \$router->resource('%s', ...) with a store action in the routes.", substr($path, 1));
        $store = array_find($routes, static fn(Route $route): bool => self::stores($route, $path))
            ?? throw new RuntimeException($message);
        $version = $store->version ?? throw new LogicException('A routes file declares its routes in its version.');
        $this->assertEjectable($name, $version);

        return [$store->rules, $version];
    }

    /**
     * @throws RuntimeException when the routes file of the domain already exists
     */
    private function assertEjectable(string $name, int $version): void
    {
        $file = DomainFiles::routesFile($name, $version);

        if (is_file($this->basePath . '/' . $file)) {
            throw new RuntimeException(sprintf(
                '%s already exists: move its routes to routes/v%d.php and delete it, then run the command again.',
                $file,
                $version,
            ));
        }
    }

    /**
     * Whether the route is the store action of a `$router->resource()` at this path.
     */
    private static function stores(Route $route, string $path): bool
    {
        return $route->method === 'POST' && $route->handler instanceof Closure && str_ends_with($route->path, $path);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use LogicException;
use Orbel\Data\ResourceActions;
use Orbel\Http\HttpException;
use Orbel\Validation\DeclaredRules;
use Orbel\Validation\Rule;
use Orbel\Validation\StoredRow;

/**
 * Collects routes and matches requests.
 *
 * Static paths are matched in O(1) with a hash map. Dynamic paths are indexed by method and
 * segment count, so a lookup only scans routes with the same shape.
 */
final class Router
{
    private const array RESOURCE_ACTIONS = ['index', 'show', 'store', 'update', 'destroy'];

    /** @var list<Route> every route, in the order of the route files */
    public private(set) array $routes = [];

    /** @var array<string, array<string, Route>> method => path => route */
    private array $static = [];

    /** @var array<string, array<int, list<Route>>> method => segment count => routes */
    private array $dynamic = [];

    /** @var array<string, array<string, true>> the path of each route, by method */
    private array $declared = [];

    private string $prefix = '';

    private ?int $version = null;

    /**
     * @param array{class-string, string}|Closure $handler
     */
    public function get(string $path, array|Closure $handler): Route
    {
        return $this->add('GET', $path, $handler);
    }

    /**
     * @param array{class-string, string}|Closure $handler
     */
    public function post(string $path, array|Closure $handler): Route
    {
        return $this->add('POST', $path, $handler);
    }

    /**
     * @param array{class-string, string}|Closure $handler
     */
    public function put(string $path, array|Closure $handler): Route
    {
        return $this->add('PUT', $path, $handler);
    }

    /**
     * @param array{class-string, string}|Closure $handler
     */
    public function patch(string $path, array|Closure $handler): Route
    {
        return $this->add('PATCH', $path, $handler);
    }

    /**
     * @param array{class-string, string}|Closure $handler
     */
    public function delete(string $path, array|Closure $handler): Route
    {
        return $this->add('DELETE', $path, $handler);
    }

    /**
     * Declares a whole JSON API for a resource, stored in `storage/data/{name}.json`:
     * list (paginated), show, create (validated by the rules), partial update and delete.
     *
     * ```php
     * $router->resource('products', ['name' => 'required|string|max:120', 'price' => 'required|integer|min:0']);
     * ```
     *
     * @param array<string, string> $rules field => "required|string|max:80"
     * @param list<string> $only a subset of index, show, store, update and destroy
     */
    public function resource(string $name, array $rules, array $only = self::RESOURCE_ACTIONS): ResourceRoutes
    {
        $rules = DeclaredRules::of($rules);
        $declarations = $this->resourceRoutes(new ResourceActions($name, new StoredRow($rules)->typed(...)), $rules);
        $actions = array_intersect(self::RESOURCE_ACTIONS, $only);
        $routes = array_map(static fn(string $action): Route => $declarations[$action]($name), $actions);

        return new ResourceRoutes(array_combine($actions, $routes));
    }

    /**
     * The declaration of each action of a resource, from the name of the resource.
     *
     * @param array<string, string> $rules
     *
     * @return array<string, Closure(string): Route>
     */
    private function resourceRoutes(ResourceActions $actions, array $rules): array
    {
        $row = ResponseSchema::row($rules);

        return [
            'index' => fn(string $name): Route => $this->get($name, $actions->index())->summary('List ' . $name)
                ->rules(Rule::filters($rules))->responseSchema(ResponseSchema::rows($rules)),
            'show' => fn(string $name): Route => $this->get($name . '/{id}', $actions->show())
                ->summary('Show one of ' . $name)->responseSchema($row),
            'store' => fn(string $name): Route => $this->post($name, $actions->store())->summary('Create in ' . $name)
                ->rules($rules)->responseSchema($row),
            'update' => fn(string $name): Route => $this->patch($name . '/{id}', $actions->update())
                ->summary('Update in ' . $name)->rules(Rule::optional($rules))->responseSchema($row),
            'destroy' => fn(string $name): Route => $this->delete($name . '/{id}', $actions->destroy())
                ->summary('Delete from ' . $name),
        ];
    }

    /**
     * Declares the routes of one API version under the `/v{n}` prefix, one function per domain:
     * `$router->version(1, Users::routes(...), Orders::routes(...))`.
     *
     * @param Closure(self): void ...$routes
     */
    public function version(int $version, Closure ...$routes): void
    {
        foreach ($routes as $domain) {
            $this->within('/v' . $version, $version, $domain);
        }
    }

    /**
     * @param Closure(self): void $routes
     */
    public function group(string $prefix, Closure $routes): void
    {
        $this->within($this->prefix . '/' . trim($prefix, '/'), $this->version, $routes);
    }

    /**
     * Declares routes under a prefix and in a version, then takes back those of before.
     *
     * @param Closure(self): void $routes
     */
    private function within(string $prefix, ?int $version, Closure $routes): void
    {
        $previous = [$this->prefix, $this->version];
        [$this->prefix, $this->version] = [$prefix, $version];

        try {
            $routes($this);
        } finally {
            [$this->prefix, $this->version] = $previous;
        }
    }

    /**
     * @throws HttpException 404 when no route has this path, 405 when the method is not allowed
     */
    public function match(string $method, string $path): RouteMatch
    {
        $path = self::normalize($path);

        return $this->find($method === 'HEAD' ? 'GET' : $method, $path) ?? throw $this->missing($method, $path);
    }

    /**
     * The methods a path answers, for `Allow`: with `HEAD` beside `GET`, and `OPTIONS`. Empty when no route has it.
     *
     * @return list<string>
     */
    public function allowed(string $path): array
    {
        $path = self::normalize($path);
        $methods = array_filter(
            array_keys($this->static + $this->dynamic),
            fn(string $method): bool => $this->find($method, $path) !== null,
        );
        $allowed = array_merge(...array_map(self::withHead(...), array_values($methods)));

        return $allowed === [] ? [] : [...$allowed, 'OPTIONS'];
    }

    /**
     * The columns that a `unique:<table>` rule of a route names: the JSON files refuse the same value twice there.
     *
     * @return list<string>
     */
    public function unique(string $table): array
    {
        $columns = array_map(static fn(Route $route): array => Rule::unique($route->rules, $table), $this->routes);

        return array_values(array_unique(array_merge(...$columns)));
    }

    /**
     * 404 when no route has the path, 405 with the methods it allows otherwise.
     */
    private function missing(string $method, string $path): HttpException
    {
        $allowed = $this->allowed($path);

        return $allowed === []
            ? new HttpException(404, sprintf('No route matches "%s".', $path))
            : new HttpException(405, sprintf('Method %s is not allowed on "%s".', $method, $path))
                ->headers(['Allow' => implode(', ', $allowed)]);
    }

    /**
     * @param array{class-string, string}|Closure $handler
     */
    private function add(string $method, string $path, array|Closure $handler): Route
    {
        $pattern = new PathPattern(self::normalize($this->prefix . '/' . $path), $this->version);
        $route = new Route(new Endpoint($method, $pattern), $handler);
        $this->refuseTwice($route);
        $this->routes[] = $route;
        $this->index($route);

        return $route;
    }

    /**
     * @throws LogicException when the method and path of the route are already declared
     */
    private function refuseTwice(Route $route): void
    {
        if (isset($this->declared[$route->method][$route->path])) {
            throw new LogicException(sprintf('The route %s %s is declared twice.', $route->method, $route->path));
        }

        $this->declared[$route->method][$route->path] = true;
    }

    /**
     * Files the route in the hash map of static paths, or among the dynamic paths of its segment count.
     */
    private function index(Route $route): void
    {
        if ($route->pattern->isStatic) {
            $this->static[$route->method][$route->path] = $route;

            return;
        }

        $this->dynamic[$route->method][self::segments($route->path)][] = $route;
    }

    private function find(string $method, string $path): ?RouteMatch
    {
        $route = $this->static[$method][$path] ?? null;

        return $route === null ? $this->findDynamic($method, $path) : new RouteMatch($route, []);
    }

    /**
     * The first dynamic route of the method that matches the path, among those with as many segments: O(k) for k
     * such routes.
     */
    private function findDynamic(string $method, string $path): ?RouteMatch
    {
        $candidates = $this->dynamic[$method][self::segments($path)] ?? [];
        $route = array_find(
            $candidates,
            static fn(Route $candidate): bool => $candidate->pattern->match($path) !== null,
        );

        return $route === null ? null : new RouteMatch($route, (array) $route->pattern->match($path));
    }

    /**
     * @return list<string>
     */
    private static function withHead(string $method): array
    {
        return $method === 'GET' ? ['GET', 'HEAD'] : [$method];
    }

    private static function normalize(string $path): string
    {
        return '/' . trim((string) preg_replace('#/+#', '/', $path), '/');
    }

    private static function segments(string $path): int
    {
        return substr_count($path, '/');
    }
}

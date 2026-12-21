<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use LogicException;
use Orbel\Data\ResourceActions;
use Orbel\Http\HttpException;
use Orbel\Validation\Rule;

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
        $actions = new ResourceActions($name);
        $member = $name . '/{id}';
        $row = ResponseSchema::row($rules);
        $routes = [];

        foreach (array_intersect(self::RESOURCE_ACTIONS, $only) as $action) {
            $routes[$action] = match ($action) {
                'index' => $this->get($name, $actions->index())
                    ->summary('List ' . $name)
                    ->rules(Rule::filters($rules))
                    ->responseSchema(ResponseSchema::rows($rules)),
                'show' => $this->get($member, $actions->show())->summary('Show one of ' . $name)->responseSchema($row),
                'store' => $this->post($name, $actions->store())
                    ->summary('Create in ' . $name)
                    ->rules($rules)
                    ->responseSchema($row),
                'update' => $this->patch($member, $actions->update())
                    ->summary('Update in ' . $name)
                    ->rules(Rule::optional($rules))
                    ->responseSchema($row),
                'destroy' => $this->delete($member, $actions->destroy())->summary('Delete from ' . $name),
            };
        }

        return new ResourceRoutes($routes);
    }

    /**
     * Declares the routes of one API version under the `/v{n}` prefix.
     *
     * @param Closure(self): void $routes
     */
    public function version(int $version, Closure $routes): void
    {
        $previous = [$this->prefix, $this->version];
        [$this->prefix, $this->version] = ['/v' . $version, $version];

        try {
            $routes($this);
        } finally {
            [$this->prefix, $this->version] = $previous;
        }
    }

    /**
     * @param Closure(self): void $routes
     */
    public function group(string $prefix, Closure $routes): void
    {
        $previous = $this->prefix;
        $this->prefix .= '/' . trim($prefix, '/');

        try {
            $routes($this);
        } finally {
            $this->prefix = $previous;
        }
    }

    /**
     * @throws HttpException 404 when no route has this path, 405 when the method is not allowed
     */
    public function match(string $method, string $path): RouteMatch
    {
        $path = self::normalize($path);
        $match = $this->find($method === 'HEAD' ? 'GET' : $method, $path);

        if ($match !== null) {
            return $match;
        }

        $allowed = $this->allowed($path);

        if ($allowed === []) {
            throw new HttpException(404, sprintf('No route matches "%s".', $path));
        }

        $detail = sprintf('Method %s is not allowed on "%s".', $method, $path);

        throw new HttpException(405, $detail, headers: ['Allow' => implode(', ', $allowed)]);
    }

    /**
     * @param array{class-string, string}|Closure $handler
     */
    private function add(string $method, string $path, array|Closure $handler): Route
    {
        $pattern = new PathPattern(self::normalize($this->prefix . '/' . $path));
        $route = new Route($method, $pattern, $handler, $this->version);

        if (isset($this->declared[$method][$route->path])) {
            throw new LogicException(sprintf('The route %s %s is declared twice.', $method, $route->path));
        }

        $this->declared[$method][$route->path] = true;
        $this->routes[] = $route;

        if ($route->pattern->isStatic) {
            $this->static[$method][$route->path] = $route;
        } else {
            $this->dynamic[$method][self::segments($route->path)][] = $route;
        }

        return $route;
    }

    private function find(string $method, string $path): ?RouteMatch
    {
        $route = $this->static[$method][$path] ?? null;

        if ($route !== null) {
            return new RouteMatch($route, []);
        }

        foreach ($this->dynamic[$method][self::segments($path)] ?? [] as $candidate) {
            $parameters = $candidate->pattern->match($path);

            if ($parameters !== null) {
                return new RouteMatch($candidate, $parameters);
            }
        }

        return null;
    }

    /**
     * The methods a path answers, for `Allow`: with `HEAD` beside `GET`, and `OPTIONS`. Empty when no route has it.
     *
     * @return list<string>
     */
    public function allowed(string $path): array
    {
        $path = self::normalize($path);
        $allowed = [];

        foreach (array_keys($this->static + $this->dynamic) as $method) {
            if ($this->find($method, $path) !== null) {
                $allowed = [...$allowed, $method, ...($method === 'GET' ? ['HEAD'] : [])];
            }
        }

        return $allowed === [] ? [] : [...$allowed, 'OPTIONS'];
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

<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use Orbel\Http\HttpException;

/**
 * Collects routes and matches requests.
 *
 * Static paths are matched in O(1) with a hash map. Dynamic paths are indexed by method and
 * segment count, so a lookup only scans routes with the same shape.
 */
final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    /** @var array<string, array<string, Route>> method => path => route */
    private array $static = [];

    /** @var array<string, array<int, list<Route>>> method => segment count => routes */
    private array $dynamic = [];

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

        $allowed = $this->allowedMethods($path);

        if ($allowed === []) {
            throw new HttpException(404, sprintf('No route matches "%s".', $path));
        }

        throw new HttpException(405, sprintf('Method %s is not allowed on "%s".', $method, $path), headers: ['Allow' => implode(', ', $allowed)]);
    }

    /**
     * @return list<Route>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    /**
     * @param array{class-string, string}|Closure $handler
     */
    private function add(string $method, string $path, array|Closure $handler): Route
    {
        $route = new Route($method, new PathPattern(self::normalize($this->prefix . '/' . $path)), $handler);

        if ($this->version !== null) {
            $route->inVersion($this->version);
        }

        $this->routes[] = $route;

        if ($route->pattern->isStatic) {
            $this->static[$method][$route->path()] = $route;
        } else {
            $this->dynamic[$method][self::segments($route->path())][] = $route;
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
     * @return list<string>
     */
    private function allowedMethods(string $path): array
    {
        $allowed = [];

        foreach (array_keys($this->static + $this->dynamic) as $method) {
            if ($this->find($method, $path) !== null) {
                $allowed[] = $method;
            }
        }

        return $allowed;
    }

    private static function normalize(string $path): string
    {
        $path = '/' . trim((string) preg_replace('#/+#', '/', $path), '/');

        return $path;
    }

    private static function segments(string $path): int
    {
        return substr_count($path, '/');
    }
}

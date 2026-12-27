<?php

declare(strict_types=1);

namespace Orbel\Routing;

use InvalidArgumentException;
use LogicException;
use Orbel\Http\Deprecation;
use Orbel\Http\HttpException;
use Orbel\Http\RequestPath;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Every route of the API, by version, and the one that answers a request.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Router
{
    /** @var list<Endpoint> in the order of declaration */
    public private(set) array $endpoints = [];

    /** @var array<int, Deprecation|null> each version, with its end once it is announced */
    public private(set) array $versions = [];

    private readonly RouteTree $tree;

    public function __construct(private readonly ContainerInterface $container)
    {
        $this->tree = new RouteTree();
    }

    /**
     * @param list<Route|Group> $routes
     *
     * @throws InvalidArgumentException when a route cannot work
     */
    public function add(array $routes, ?int $version = null): void
    {
        foreach (Group::flatten($routes) as $route) {
            $this->addRoute($version === null ? $route : $route->within('/v' . $version), $version);
        }
    }

    /**
     * @throws LogicException when the version is not a number from 1, or is declared twice
     */
    public function declare(int $version): void
    {
        if ($version < 1 || array_key_exists($version, $this->versions)) {
            throw new LogicException(sprintf('The version %d is declared twice, or is not from 1.', $version));
        }

        $this->versions[$version] = null;
    }

    /**
     * @throws LogicException when the version is not declared before
     */
    public function deprecate(int $version, Deprecation $deprecation): void
    {
        if (!array_key_exists($version, $this->versions)) {
            $message = 'Version %d is not open: write ->versions(%1$d) before what names it.';

            throw new LogicException(sprintf($message, $version));
        }

        $this->versions[$version] = $deprecation;
    }

    public function deprecation(?int $version): ?Deprecation
    {
        return $version === null ? null : $this->versions[$version] ?? null;
    }

    /**
     * The routes of the path of the request. `Accept-Version: 1` finds `/v1/users` for `/users`, and never changes a
     * path that a route already has.
     *
     * @throws HttpException 404 when no route has the path
     */
    public function match(ServerRequestInterface $request): RouteMatch
    {
        return $this->find($request)
            ?? throw new HttpException(404, sprintf('No route matches "%s".', RequestPath::of($request)));
    }

    /**
     * The routes of the path of the request, or null when no route has it.
     */
    public function find(ServerRequestInterface $request): ?RouteMatch
    {
        $path = RequestPath::of($request);
        $version = ltrim($request->getHeaderLine('Accept-Version'), 'v');
        $match = $this->tree->match($path);

        if ($match === null && ctype_digit($version)) {
            $match = $this->tree->match(sprintf('/v%s%s', $version, $path));
        }

        return $match;
    }

    /**
     * Whether the path names a version itself, such as `/v1/users`: the answer of any other depends on
     * `Accept-Version`.
     */
    public static function isVersioned(string $path): bool
    {
        return preg_match('#^/v[1-9][0-9]*(?:/|\z)#', $path) === 1;
    }

    private function addRoute(Route $route, ?int $version): void
    {
        try {
            $endpoint = new Endpoint($route, $version, new Action($route, $this->container));
            $this->tree->add($endpoint);
        } catch (InvalidArgumentException $error) {
            $message = sprintf('The route %s %s: %s', $route->method, $route->path, $error->getMessage());

            throw new InvalidArgumentException($message, 0, $error);
        }

        $this->endpoints[] = $endpoint;
    }
}

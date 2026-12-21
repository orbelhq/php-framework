<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Turns a tool call into a request to its route, with the headers of the MCP request (such as `Authorization`), so
 * it runs the route middleware and validation like any other.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ToolRequests
{
    public function __construct(private ServerRequestInterface $request, private Router $router) {}

    /**
     * The request of a tool call to its route, or the error when a path argument is missing, empty or not a scalar,
     * or when the path would reach another route.
     *
     * @param array<mixed> $arguments
     */
    public function of(Route $route, array $arguments): ServerRequestInterface|string
    {
        $names = array_keys($route->pattern->parameters);
        $missing = array_find($names, static fn(string $name): bool => self::segment($arguments[$name] ?? null) === '');

        return $missing === null
            ? $this->routed($route, $arguments, $names)
            : sprintf('The argument "%s" is required: a string or a number, not empty.', $missing);
    }

    /**
     * The path argument as a segment of the path, or `''` when it is empty or not a scalar.
     */
    private static function segment(mixed $value): string
    {
        return is_scalar($value) ? rawurlencode((string) $value) : '';
    }

    /**
     * @param array<mixed> $arguments
     * @param list<string> $names the names of the path parameters
     */
    private function routed(Route $route, array $arguments, array $names): ServerRequestInterface|string
    {
        $path = array_reduce(
            $names,
            static fn(string $path, string $name): string => (string) preg_replace(
                '/\{' . $name . '(:[a-z]+)?\}/',
                self::segment($arguments[$name]),
                $path,
            ),
            $route->path,
        );

        return $this->reaches($route, $path)
            ? $this->toRoute($route, $path, array_diff_key($arguments, array_flip($names)))
            : sprintf('The arguments of %s do not match its path %s.', $route->toolName, $route->path);
    }

    /**
     * Whether the router sends this path to the route of the tool, and to no other.
     */
    private function reaches(Route $route, string $path): bool
    {
        try {
            return $this->router->match($route->method, $path)->route === $route;
        } catch (HttpException) {
            return false;
        }
    }

    /**
     * The request to the route: the other arguments are the query of a `GET`, the JSON body of any other method.
     *
     * @param array<mixed> $arguments
     */
    private function toRoute(Route $route, string $path, array $arguments): ServerRequestInterface
    {
        $request = $this->request->withMethod($route->method)->withHeader('Content-Type', 'application/json');

        return $route->method === 'GET'
            ? self::withQuery($request, $path, $arguments)
            : self::withBody($request, $path, $arguments);
    }

    /**
     * @param array<mixed> $arguments
     */
    private static function withQuery(
        ServerRequestInterface $request,
        string $path,
        array $arguments,
    ): ServerRequestInterface {
        return $request->withUri($request->getUri()->withPath($path)->withQuery(http_build_query($arguments)))
            ->withQueryParams($arguments)
            ->withBody(Stream::create(''));
    }

    /**
     * @param array<mixed> $arguments
     */
    private static function withBody(
        ServerRequestInterface $request,
        string $path,
        array $arguments,
    ): ServerRequestInterface {
        return $request->withUri($request->getUri()->withPath($path)->withQuery(''))
            ->withQueryParams([])
            ->withBody(Stream::create($arguments === [] ? '' : Json::encode($arguments)));
    }
}

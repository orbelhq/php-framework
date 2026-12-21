<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Mcp\Server;
use Orbel\Mcp\Tools;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Override;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The routes exposed as MCP tools. A call becomes a request to the route, with the headers of the MCP
 * request (such as `Authorization`), so it runs the route middleware and validation like any other.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteTools implements Tools
{
    /**
     * @param list<Route> $routes
     */
    public function __construct(
        private array $routes,
        private RequestHandlerInterface $handler,
        private ServerRequestInterface $request,
        private Router $router,
    ) {}

    #[Override]
    public function list(): array
    {
        return array_map(static fn(Route $route): array => [
            'name' => $route->getToolName(),
            'title' => $route->getSummary(),
            'description' => trim($route->getSummary() . "\n\n" . $route->getDescription()),
            'inputSchema' => OpenApi::inputSchema($route),
            'annotations' => ['readOnlyHint' => $route->method === 'GET'],
        ], $this->routes);
    }

    #[Override]
    public function call(string $name, array $arguments): ?array
    {
        foreach ($this->routes as $route) {
            if ($route->getToolName() === $name) {
                $request = $this->request($route, $arguments);

                if (is_string($request)) {
                    return Server::text($request, true);
                }

                $response = $this->handler->handle($request);
                $body = (string) $response->getBody();
                $data = json_decode($body, true);

                return Server::text($body, $response->getStatusCode() >= 400)
                    + (is_array($data) ? ['structuredContent' => $data] : []);
            }
        }

        return null;
    }

    /**
     * The request of a tool call to its route, or the error when a path argument is missing, empty or not a scalar,
     * or when the path would reach another route.
     *
     * @param array<mixed> $arguments
     */
    private function request(Route $route, array $arguments): ServerRequestInterface|string
    {
        $path = $route->getPath();

        foreach (array_keys($route->pattern->parameters) as $parameter) {
            $value = $arguments[$parameter] ?? null;

            if (!is_scalar($value) || (string) $value === '') {
                return sprintf('The argument "%s" is required: a string or a number, not empty.', $parameter);
            }

            $path = (string) preg_replace('/\{' . $parameter . '(:[a-z]+)?\}/', rawurlencode((string) $value), $path);
            unset($arguments[$parameter]);
        }

        if (!$this->reaches($route, $path)) {
            return sprintf('The arguments of %s do not match its path %s.', $route->getToolName(), $route->getPath());
        }

        $inQuery = $route->method === 'GET';
        $uri = $this->request->getUri()->withPath($path)->withQuery($inQuery ? http_build_query($arguments) : '');

        return $this->request
            ->withMethod($route->method)
            ->withUri($uri)
            ->withQueryParams($inQuery ? $arguments : [])
            ->withHeader('Content-Type', 'application/json')
            ->withBody(Stream::create($inQuery || $arguments === [] ? '' : Json::encode($arguments)));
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
}

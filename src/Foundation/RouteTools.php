<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Http\Json;
use Orbel\Mcp\Server;
use Orbel\Mcp\Tools;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Route;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The routes exposed as MCP tools. A call becomes a request to the route, with the headers of the MCP
 * request (such as `Authorization`), so it runs the route middleware and validation like any other.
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
    ) {}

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

    public function call(string $name, array $arguments): ?array
    {
        foreach ($this->routes as $route) {
            if ($route->getToolName() === $name) {
                $response = $this->handler->handle($this->request($route, $arguments));
                $body = (string) $response->getBody();
                $data = json_decode($body, true);

                return Server::text($body, $response->getStatusCode() >= 400)
                    + (is_array($data) ? ['structuredContent' => $data] : []);
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $arguments
     */
    private function request(Route $route, array $arguments): ServerRequestInterface
    {
        $path = $route->getPath();

        foreach (array_keys($route->pattern->parameters) as $parameter) {
            $value = $arguments[$parameter] ?? '';
            $segment = rawurlencode(is_scalar($value) ? (string) $value : '');
            $path = (string) preg_replace('/\{' . $parameter . '(:[a-z]+)?\}/', $segment, $path);
            unset($arguments[$parameter]);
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
}

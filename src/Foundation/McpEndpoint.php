<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Http\Json;
use Orbel\Http\ProblemDetails;
use Orbel\Mcp\Server;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Serves the routes declared with `->mcp()` as MCP tools on `/mcp` (Streamable HTTP transport, JSON
 * responses). Every other request, and `/mcp` when no route is exposed, goes to the next handler.
 */
final readonly class McpEndpoint implements RequestHandlerInterface
{
    public const PATH = '/mcp';

    public function __construct(private Router $router, private RequestHandlerInterface $next) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $routes = array_values(array_filter($this->router->routes(), static fn(Route $route): bool => $route->isMcp()));

        if ($request->getUri()->getPath() !== self::PATH || $routes === []) {
            return $this->next->handle($request);
        }

        if ($request->getMethod() !== 'POST') {
            return ProblemDetails::response(405, 'Send MCP messages with POST.', headers: ['Allow' => 'POST']);
        }

        if (!Json::sentBy($request)) {
            return ProblemDetails::response(415, 'Send MCP messages as application/json.');
        }

        $server = new Server(Application::VERSION, new RouteTools($routes, $this->next, $request, $this->router));
        $response = $server->respond(json_decode(Json::body($request), true));

        if ($response === null) {
            return new Response(202);
        }

        return new Response(200, ['Content-Type' => 'application/json'], Json::encode($response));
    }
}

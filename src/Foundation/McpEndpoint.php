<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Http\Json;
use Orbel\Http\ProblemDetails;
use Orbel\Mcp\Server;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Orbel\Session\RequireSession;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Serves the routes declared with `->mcp()` as MCP tools on `/mcp` (Streamable HTTP transport, JSON
 * responses). Every other request, and `/mcp` when no route is exposed, goes to the dispatcher.
 *
 * A message must be sent as `application/json` and from no other origin than the API itself: a page of another
 * site, or of a DNS name rebound to a local API, never calls a tool. A tool call runs the global middleware again,
 * then the route. A route that requires a session is only a tool for a request that has one.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class McpEndpoint implements RequestHandlerInterface
{
    public const string PATH = '/mcp';

    private const string FOREIGN = 'MCP messages from another origin are refused.';

    /**
     * @param list<MiddlewareInterface> $middleware the global middleware, run again for each tool call
     */
    public function __construct(
        private Router $router,
        private RouteDispatcher $dispatcher,
        private array $middleware = [],
    ) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $routes = array_values(array_filter($this->router->routes(), static fn(Route $route): bool => $route->isMcp()));

        if ($request->getUri()->getPath() !== self::PATH || $routes === []) {
            return $this->dispatcher->handle($request);
        }

        $refusal = self::refusal($request);

        if ($refusal !== null) {
            return $refusal;
        }

        $tools = array_values(array_filter($routes, fn(Route $route): bool => $this->callable($route, $request)));
        $handler = new Pipeline($this->middleware, $this->dispatcher);
        $server = new Server(Application::VERSION, new RouteTools($tools, $handler, $request, $this->router));
        $response = $server->answer(Json::body($request));

        if ($response === null) {
            return new Response(202);
        }

        return new Response(200, ['Content-Type' => 'application/json'], Json::encode($response));
    }

    /**
     * The `405`, `415` or `403` of a request that is not an MCP message of this API, or null.
     */
    private static function refusal(ServerRequestInterface $request): ?ResponseInterface
    {
        return match (true) {
            $request->getMethod() !== 'POST' => ProblemDetails::response(
                405,
                'Send MCP messages with POST.',
                headers: ['Allow' => 'POST'],
            ),
            !Json::sentBy($request) => ProblemDetails::response(415, 'Send MCP messages as application/json.'),
            !self::sameOrigin($request) => ProblemDetails::response(403, self::FOREIGN),
            default => null,
        };
    }

    /**
     * Whether the `Origin` header, when sent, names the host the request was sent to.
     */
    private static function sameOrigin(ServerRequestInterface $request): bool
    {
        $origin = $request->getHeaderLine('Origin');

        if ($origin === '') {
            return true;
        }

        $url = parse_url($origin);
        $host = ($url['host'] ?? '') . (isset($url['port']) ? ':' . $url['port'] : '');

        return $host !== '' && strcasecmp($host, $request->getHeaderLine('Host')) === 0;
    }

    /**
     * Whether the request may call the route: it has the session that the route requires, if any.
     */
    private function callable(Route $route, ServerRequestInterface $request): bool
    {
        foreach ($route->getMiddleware() as $middleware) {
            $guard = $middleware === RequireSession::class ? $this->dispatcher->resolve($middleware) : $middleware;

            if ($guard instanceof RequireSession && $guard->find($request) === null) {
                return false;
            }
        }

        return true;
    }
}

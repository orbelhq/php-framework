<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Http\Json;
use Orbel\Http\ProblemDetails;
use Orbel\Mcp\Server;
use Orbel\Routing\Route;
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
 * A message must be sent as `application/json` and from no other origin than the API itself, on one of its
 * {@see Hosts}: a page of another site, or of a DNS name rebound to the API, never calls a tool. A tool call runs
 * the global middleware again, then the route. A route that requires a session is only a tool for a request that
 * has one.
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
    public function __construct(private RouteDispatcher $dispatcher, private array $middleware = []) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $routes = $this->exposed($request);

        return $routes === []
            ? $this->dispatcher->handle($request)
            : ($this->refusal($request) ?? $this->answer($routes, $request));
    }

    /**
     * The routes exposed as tools, on `/mcp` only.
     *
     * @return array<int, Route>
     */
    private function exposed(ServerRequestInterface $request): array
    {
        return $request->getUri()->getPath() === self::PATH
            ? array_filter($this->dispatcher->router()->routes, static fn(Route $route): bool => $route->mcp)
            : [];
    }

    /**
     * @param array<int, Route> $routes
     */
    private function answer(array $routes, ServerRequestInterface $request): ResponseInterface
    {
        $handler = new Pipeline($this->middleware, $this->dispatcher);
        $calls = new RouteCalls($handler, new ToolRequests($request, $this->dispatcher->router()));
        $server = new Server(Application::VERSION, new RouteTools($this->tools($routes, $request), $calls));
        $response = $server->answer(Json::body($request));

        return $response === null
            ? new Response(202)
            : new Response(200, ['Content-Type' => 'application/json'], Json::encode($response));
    }

    /**
     * The `405`, `415` or `403` of a request that is not an MCP message of this API, or null.
     */
    private function refusal(ServerRequestInterface $request): ?ResponseInterface
    {
        return $request->getMethod() === 'POST'
            ? $this->refusedMessage($request)
            : ProblemDetails::response(405, 'Send MCP messages with POST.', headers: ['Allow' => 'POST']);
    }

    private function refusedMessage(ServerRequestInterface $request): ?ResponseInterface
    {
        return match (true) {
            !Json::sentBy($request) => ProblemDetails::response(415, 'Send MCP messages as application/json.'),
            !$this->isOwnOrigin($request) => ProblemDetails::response(403, self::FOREIGN),
            default => null,
        };
    }

    /**
     * Whether the `Origin` header, when sent, names the host the request was sent to, and that host is one of the
     * API: a rebound DNS name is both the origin and the host.
     */
    private function isOwnOrigin(ServerRequestInterface $request): bool
    {
        $origin = $request->getHeaderLine('Origin');
        $host = $request->getHeaderLine('Host');

        return $origin === ''
            || (self::isHost(self::hostOf($origin), $host) && $this->dispatcher->hosts()->own($host));
    }

    /**
     * The host and port of an origin, such as `localhost:8000`.
     */
    private static function hostOf(string $origin): string
    {
        $url = parse_url($origin);

        return ($url['host'] ?? '') . (isset($url['port']) ? ':' . $url['port'] : '');
    }

    private static function isHost(string $host, string $expected): bool
    {
        return $host !== '' && strcasecmp($host, $expected) === 0;
    }

    /**
     * The routes that the request may call: it has the session that a route requires, if any. Each guard reads the
     * session once, whatever the number of routes it guards.
     *
     * @param array<int, Route> $routes
     *
     * @return list<Route>
     */
    private function tools(array $routes, ServerRequestInterface $request): array
    {
        $guards = array_map($this->guards(...), $routes);
        $closed = array_filter(
            array_replace([], ...$guards),
            static fn(RequireSession $guard): bool => $guard->find($request) === null,
        );
        $open = array_filter($guards, static fn(array $own): bool => array_intersect_key($own, $closed) === []);

        return array_values(array_intersect_key($routes, $open));
    }

    /**
     * @return array<int, RequireSession> the session guards of the route, by object id
     */
    private function guards(Route $route): array
    {
        $guards = array_filter(
            array_map($this->guard(...), $route->middleware),
            static fn(?RequireSession $guard): bool => $guard instanceof RequireSession,
        );

        return array_combine(array_map(spl_object_id(...), $guards), $guards);
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface $middleware
     */
    private function guard(string|MiddlewareInterface $middleware): ?RequireSession
    {
        $guard = $middleware === RequireSession::class ? $this->dispatcher->resolve($middleware) : $middleware;

        return $guard instanceof RequireSession ? $guard : null;
    }
}

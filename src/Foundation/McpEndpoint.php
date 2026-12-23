<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Codec\Json;
use Orbel\Http\HttpException;
use Orbel\Http\JsonBody;
use Orbel\Mcp\Server;
use Orbel\Routing\Endpoint;
use Orbel\Routing\OpenApi;
use Orbel\Session\RequireSession;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Serves the routes that are tools to an AI agent, on `POST /mcp` (Streamable HTTP transport, JSON responses). Any
 * other request, and `/mcp` when no route is a tool, goes to the routes.
 *
 * A message must be sent as `application/json` and from no other origin than the API itself, on one of its
 * {@see Hosts}: a page of another site, or of a DNS name rebound to the API, never calls a tool. The middlewares of
 * the API ran around the message: a call then goes straight to its route, inside the middlewares of that route.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class McpEndpoint implements RequestHandlerInterface
{
    private const string PATH = '/mcp';

    public function __construct(private Application $app, private RequestHandlerInterface $routes) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $tools = $request->getUri()->getPath() === self::PATH
            ? array_filter($this->app->router->endpoints, static fn(Endpoint $one): bool => $one->route->isTool)
            : [];

        if ($tools === []) {
            return $this->routes->handle($request);
        }

        $this->check($request);

        return $this->answer(array_values($tools), $request);
    }

    /**
     * @param list<Endpoint> $tools
     */
    private function answer(array $tools, ServerRequestInterface $request): ResponseInterface
    {
        $calls = new ToolCalls($request, $this->routes);
        $server = new Server($this->app->identity(), new RouteTools($this->visible($tools, $request), $calls));
        $answer = $server->answer(JsonBody::body($request), $request);

        return $answer === null
            ? new Response(202)
            : new Response($answer->status, ['Content-Type' => 'application/json'], Json::encode($answer->message));
    }

    /**
     * @throws HttpException 405, 415 or 403 when the request is not an MCP message of this API
     */
    private function check(ServerRequestInterface $request): void
    {
        if ($request->getMethod() !== 'POST') {
            throw new HttpException(405, 'Send MCP messages with POST.')->headers(['Allow' => 'POST']);
        }

        if (!JsonBody::sentBy($request)) {
            throw new HttpException(415, 'Send MCP messages as application/json.');
        }

        if ($request->hasHeader('Origin') && !$this->isOwnOrigin($request)) {
            throw new HttpException(403, 'MCP messages from another origin are refused.');
        }
    }

    /**
     * Whether the `Origin` names the host that the request was sent to, and that host is one of the API: a rebound DNS
     * name is both the origin and the host.
     */
    private function isOwnOrigin(ServerRequestInterface $request): bool
    {
        $host = $request->getHeaderLine('Host');
        $origin = parse_url($request->getHeaderLine('Origin'));
        $parts = is_array($origin) ? $origin + ['host' => '', 'port' => ''] : ['host' => '', 'port' => ''];
        $sent = rtrim($parts['host'] . ':' . $parts['port'], ':');

        return $sent !== '' && strcasecmp($sent, $host) === 0
            && $this->app->container->make(Hosts::class)->own($host);
    }

    /**
     * The tools that the request may call: one that needs a session is only listed to a request that has one.
     *
     * @param list<Endpoint> $tools
     *
     * @return list<Endpoint>
     */
    private function visible(array $tools, ServerRequestInterface $request): array
    {
        $isSignedIn = $this->app->container->make(RequireSession::class)->find($request) !== null;

        return array_values(array_filter(
            $tools,
            static fn(Endpoint $tool): bool => $isSignedIn || !OpenApi::needsSession($tool->route),
        ));
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Codec\Json;
use Orbel\Http\HttpException;
use Orbel\Http\JsonBody;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Serves the routes that are tools to an AI agent, on `POST /mcp` (Streamable HTTP transport, JSON responses). Any
 * other request goes to the routes.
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

    public function __construct(
        private ToolServer $server,
        private Hosts $hosts,
        private RequestHandlerInterface $routes,
    ) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (EntryPoints::path($request) !== self::PATH) {
            return $this->routes->handle($request);
        }

        $this->check($request);
        $answer = $this->server->answer($request, $this->routes);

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
            throw new HttpException(405, 'Send MCP messages with POST.')->withHeaders(['Allow' => 'POST']);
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
            && $this->hosts->own($host);
    }
}

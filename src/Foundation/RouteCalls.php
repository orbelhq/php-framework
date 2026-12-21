<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Mcp\Server;
use Orbel\Routing\Route;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Calls the route of an MCP tool through the handler, and turns its response into the tool result: the body as
 * text, an error from `400` on, and the JSON body as structured content.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteCalls
{
    public function __construct(private RequestHandlerInterface $handler, private ToolRequests $requests) {}

    /**
     * @param array<mixed> $arguments
     *
     * @return array<string, mixed>
     */
    public function call(Route $route, array $arguments): array
    {
        $request = $this->requests->of($route, $arguments);

        return is_string($request) ? Server::text($request, true) : self::result($this->handler->handle($request));
    }

    /**
     * @return array<string, mixed>
     */
    private static function result(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        $structured = json_decode($body, true);

        return Server::text($body, $response->getStatusCode() >= 400)
            + (is_array($structured) ? ['structuredContent' => $structured] : []);
    }
}

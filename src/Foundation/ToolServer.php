<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Http\JsonBody;
use Orbel\Mcp\Answer;
use Orbel\Mcp\Server;
use Orbel\Routing\Endpoint;
use Orbel\Routing\OpenApi;
use Orbel\Session\RequireSession;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The routes that are tools, as an MCP server gives them to the client of a request.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ToolServer
{
    /**
     * @param array{name: string, version: string} $identity who the server says it is
     * @param list<Endpoint> $tools
     */
    public function __construct(private array $identity, private array $tools, private RequireSession $session) {}

    /**
     * Answers the message that the request carries; a call of a tool is a request to the routes.
     *
     * @return Answer|null null for a notification, which gets no answer
     */
    public function answer(ServerRequestInterface $request, RequestHandlerInterface $routes): ?Answer
    {
        $tools = new RouteTools($this->visible($request), new ToolCalls($request, $routes));

        return new Server($this->identity, $tools)->answer(JsonBody::body($request), $request);
    }

    /**
     * The tools that the request may call: one that needs a session is only listed to a request that has one.
     *
     * @return list<Endpoint>
     */
    private function visible(ServerRequestInterface $request): array
    {
        $isSignedIn = $this->session->find($request) !== null;

        return array_values(array_filter(
            $this->tools,
            static fn(Endpoint $tool): bool => $isSignedIn || !OpenApi::needsSession($tool->route),
        ));
    }
}

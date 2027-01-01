<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Toolbox;

use Closure;
use LogicException;
use Orbel\Composition\Package\ToolServices;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Tools\ToolServer;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Route;
use Orbel\Security\IssuedTokens;
use Override;

/**
 * Says `/v1/a, /v1/b` at `/tools`. Calls the address that follows `/call` by the route of `X-Tool`, and says at `/use`
 * whether the caller can use this route. `/stop` refuses each call.
 */
final readonly class Toolbox implements ToolServer
{
    public function __construct(private ToolServices $core) {}

    #[Override]
    public function answer(Request $request, Steps $steps, Closure $call): ?OutgoingResponse
    {
        return match (true) {
            $request->path === '/tools' => $this->core->access->list($request, self::addresses(...)),
            str_starts_with($request->path, '/call') => $call(
                new Request('GET', substr($request->path, strlen('/call')), $request->headers, $request->body),
                $this->routeOf($request->header('X-Tool')),
            ),
            $request->path === '/use' => $this->use($request),
            $request->path === '/stop' => $this->core->access->refuseCall($request, self::refused(...)),
            $request->path === '/about' => new OutgoingResponse(200, $this->about()),
            default => null,
        };
    }

    private function use(Request $request): OutgoingResponse
    {
        return $this->core->access->canUse($request, $this->routeOf($request->header('X-Tool')))
            ? new OutgoingResponse(200)
            : $this->core->access->refuseTool($request, self::refused(...));
    }

    private static function refused(): OutgoingResponse
    {
        return new OutgoingResponse(404);
    }

    private function routeOf(string $path): Route
    {
        return array_find($this->core->access->routes, static fn(Route $route): bool => $route->path === $path)
            ?? throw new LogicException("{$path} is not a tool.");
    }

    private function about(): string
    {
        $tokens = $this->core->outsideAccounts;
        $browser = new Request('GET', '/', ['origin' => 'https://shop.example.com'], IncomingBody::of(''));

        return implode(', ', [
            $this->core->service->name,
            $tokens instanceof IssuedTokens ? $tokens->issuer() : '',
            json_encode($this->core->origins->allows($browser)),
        ]);
    }

    /** @param list<Route> $routes */
    private static function addresses(array $routes): OutgoingResponse
    {
        return new OutgoingResponse(200, implode(', ', array_column($routes, 'path')));
    }
}

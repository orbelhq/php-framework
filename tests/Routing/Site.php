<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use Closure;
use Orbel\Http\Outcome;
use Orbel\Http\Request;
use Orbel\Routing\App;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\Router;

final readonly class Site
{
    private App $app;

    /** @param Closure(): mixed $routes */
    public function __construct(Closure $routes, bool $isLocal = false)
    {
        $this->app = new App(new Router(RouteCollector::in($routes, 'The test'), $isLocal));
    }

    /** @param array<string, string> $headers the names are in lower case */
    public function call(string $request, string $body = '', array $headers = []): Outcome
    {
        return $this->app->handle(new Request(
            (string) strstr($request, ' ', before_needle: true),
            ltrim((string) strstr($request, ' ')),
            ['content-type' => 'application/json', ...$headers],
            static fn(int $most): string => substr($body, 0, $most),
        ));
    }
}

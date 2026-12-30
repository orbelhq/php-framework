<?php

declare(strict_types=1);

namespace Orbel\Routing;

/** @internal */
final readonly class RouteFile
{
    /**
     * @param list<Route> $routes
     * @param list<class-string> $globalMiddlewares
     */
    public function __construct(public string $name, public array $routes, public array $globalMiddlewares) {}
}

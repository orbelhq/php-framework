<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * A route matched against a request, with its typed path parameters.
 */
final readonly class RouteMatch
{
    /**
     * @param array<string, int|string> $parameters
     */
    public function __construct(public Route $route, public array $parameters) {}
}

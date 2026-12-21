<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * What a route answers: an HTTP method on a path pattern.
 */
final readonly class Endpoint
{
    public function __construct(public string $method, public PathPattern $pattern) {}
}

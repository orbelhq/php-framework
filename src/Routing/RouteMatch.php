<?php

declare(strict_types=1);

namespace Orbel\Routing;

/** @internal */
final readonly class RouteMatch
{
    /** @param list<string> $values */
    public function __construct(public Endpoint $endpoint, public array $values) {}
}

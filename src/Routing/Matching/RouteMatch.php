<?php

declare(strict_types=1);

namespace Orbel\Routing\Matching;

use Orbel\Routing\Route;

/** @internal */
final readonly class RouteMatch
{
    /** @param list<string> $values */
    public function __construct(public Route $route, public array $values) {}
}

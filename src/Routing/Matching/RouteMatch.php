<?php

declare(strict_types=1);

namespace Orbel\Routing\Matching;

use Orbel\Routing\Route;

/** @internal */
final readonly class RouteMatch
{
    /**
     * @param bool $isOpen whether its own action answers, or the other one of its feature
     * @param list<string> $values
     */
    public function __construct(public Route $route, public bool $isOpen, public array $values) {}
}

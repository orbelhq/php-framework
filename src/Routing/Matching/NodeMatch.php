<?php

declare(strict_types=1);

namespace Orbel\Routing\Matching;

/** @internal */
final readonly class NodeMatch
{
    /** @param list<string> $values */
    public function __construct(public RouteNode $node, public array $values) {}
}

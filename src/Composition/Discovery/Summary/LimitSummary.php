<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

use Orbel\Security\Limits\Limit;

/** @internal */
final readonly class LimitSummary
{
    /** @param list<string> $per `caller`, `ip`, or the fields whose values are counted together */
    private function __construct(public int $requests, public int $seconds, public array $per) {}

    public static function of(Limit $limit): self
    {
        return new self($limit->requests, $limit->seconds, $limit->per);
    }
}

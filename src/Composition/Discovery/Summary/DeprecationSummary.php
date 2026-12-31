<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

use Orbel\Routing\Deprecation;

/** @internal */
final readonly class DeprecationSummary
{
    /**
     * @param string $since a day in UTC, such as `2026-01-15`
     * @param string $until the day when the address may leave
     */
    private function __construct(public string $since, public string $until, public string $guide) {}

    public static function of(Deprecation $end): self
    {
        return new self($end->since->format('Y-m-d'), $end->until->format('Y-m-d'), $end->guide);
    }
}

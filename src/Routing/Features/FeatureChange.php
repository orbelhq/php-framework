<?php

declare(strict_types=1);

namespace Orbel\Routing\Features;

use DateTimeImmutable;

/** @internal */
final readonly class FeatureChange
{
    public function __construct(public string $state, public DateTimeImmutable $changedAt) {}
}

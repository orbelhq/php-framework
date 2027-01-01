<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Features;

use Orbel\Routing\Features\FeatureGuards;
use Orbel\Security\Guard;

final class Guards
{
    /** @param class-string<Guard> ...$classes */
    public static function of(string ...$classes): FeatureGuards
    {
        return new FeatureGuards(array_values($classes), static fn(string $class): object => new $class());
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Domain;

/** @internal */
final class ShortName
{
    /** `Shop\Orders\Application\PlaceOrder` gives `PlaceOrder`. */
    public static function of(string $class): string
    {
        return substr((string) strrchr("\\{$class}", '\\'), 1);
    }
}

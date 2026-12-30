<?php

declare(strict_types=1);

namespace Orbel\Domain;

/** @internal */
final class SnakeCase
{
    /** `OrderAlreadyShipped` gives `order_already_shipped`, and `PINCode` gives `pin_code`. */
    public static function of(string $name): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $name));
    }
}

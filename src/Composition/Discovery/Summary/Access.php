<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

use Orbel\Routing\Route;

/**
 * What an address asks of the one who calls it, before its guards.
 *
 * @internal
 */
enum Access: string
{
    case Public = 'public';
    case SignedIn = 'signed_in';
    case Signature = 'signature';

    public static function to(Route $route): self
    {
        return match (true) {
            $route->webhook !== null => self::Signature,
            $route->isPublic => self::Public,
            default => self::SignedIn,
        };
    }
}

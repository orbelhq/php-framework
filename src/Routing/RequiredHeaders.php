<?php

declare(strict_types=1);

namespace Orbel\Routing;

use InvalidArgumentException;

/**
 * The headers that a route may require of its clients: `If-Match`, `Idempotency-Key`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class RequiredHeaders
{
    /**
     * @param bool $takesPrecondition whether the handler checks `If-Match`
     *
     * @throws InvalidArgumentException when a header would change nothing, or when no client could send it
     */
    public static function check(Route $route, bool $takesPrecondition): void
    {
        if ($route->needsPrecondition) {
            self::checkPrecondition($route, $takesPrecondition);
        }

        if ($route->isIdempotent) {
            self::checkIdempotency($route);
        }
    }

    private static function checkPrecondition(Route $route, bool $takesPrecondition): void
    {
        if ($route->method === 'GET' || !$takesPrecondition) {
            throw new InvalidArgumentException('Only a write whose handler takes a Precondition requires If-Match.');
        }

        if ($route->isTool) {
            throw new InvalidArgumentException('An AI agent sends no If-Match: a tool cannot require it.');
        }
    }

    private static function checkIdempotency(Route $route): void
    {
        if (!in_array($route->method, ['POST', 'PATCH'], true)) {
            throw new InvalidArgumentException('Only a POST or a PATCH is idempotent(): HTTP says so of the others.');
        }

        if ($route->isTool) {
            throw new InvalidArgumentException('An AI agent sends no Idempotency-Key: a tool cannot be idempotent().');
        }
    }
}

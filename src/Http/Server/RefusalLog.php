<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Application\Caller;
use Orbel\Observability\Log;

/**
 * The refusals that somebody who watches the security of an API wants to count (O12).
 *
 * @internal
 */
final class RefusalLog
{
    public static function forbidden(Caller $caller, string $route): void
    {
        Log::warn('authz_fail', 'A guard refused a caller', self::fields($caller, $route));
    }

    public static function tooMany(Caller $caller, string $route): void
    {
        Log::warn('excess_rate_limit_exceeded', 'A caller asked too often', self::fields($caller, $route));
    }

    /** @param list<string> $wrongFields */
    public static function invalid(IncomingRequest $seen, string $errorCode, array $wrongFields): void
    {
        Log::info('input_validation_fail', 'A request was not valid', [
            ...self::fields($seen->caller, $seen->route),
            'error.type' => $errorCode,
            ...($wrongFields === [] ? [] : ['fields' => implode(', ', $wrongFields)]),
        ]);
    }

    /** @return array<string, string> */
    private static function fields(Caller $caller, string $route): array
    {
        return array_filter([
            'user.id' => $caller->id,
            'client.address' => $caller->address,
            'http.route' => $route,
        ], static fn(string $value): bool => $value !== '');
    }
}

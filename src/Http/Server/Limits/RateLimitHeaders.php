<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Limits;

use Orbel\Security\Limits\Limit;
use Orbel\Security\Limits\Quota;

/**
 * draft-ietf-httpapi-ratelimit-headers-12: it is not an RFC yet, so only this class writes them.
 *
 * @internal
 */
final class RateLimitHeaders
{
    /**
     * @param Quota $default the one of every route
     * @param list<Quota> $others
     * @param list<Limit> $limits the ones of the route
     * @return array<string, string>
     */
    public static function of(Quota $default, array $others, array $limits): array
    {
        return [
            'RateLimit-Policy' => implode(', ', array_map(self::policy(...), [$default->limit, ...$limits])),
            'RateLimit' => implode(', ', array_map(self::quota(...), [$default, ...$others])),
        ];
    }

    private static function policy(Limit $limit): string
    {
        return "\"{$limit->name}\";q={$limit->requests};w={$limit->seconds}";
    }

    private static function quota(Quota $quota): string
    {
        return "\"{$quota->limit->name}\";a={$quota->remaining()};w={$quota->secondsLeft}";
    }
}

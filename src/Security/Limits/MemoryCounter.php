<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use DateTimeImmutable;
use Override;

/**
 * Counts in the memory that all the threads of this server share, up to the part of this server (H18).
 *
 * @internal
 */
final readonly class MemoryCounter implements Counter
{
    public function __construct(private Servers $servers) {}

    #[Override]
    public function count(Limit $limit, string $key, DateTimeImmutable $now): Quota
    {
        $limit = $limit->withRequests($this->servers->shareOf($limit->requests));
        $time = $now->getTimestamp();
        $window = intdiv($time, $limit->seconds);
        $secondsLeft = $limit->seconds - $time % $limit->seconds;
        $requests = apcu_inc("orbel:{$limit->name}:{$window}:{$key}", ttl: $secondsLeft);

        // APCu may be off in a terminal, where a project runs its tests.
        return new Quota($limit, (int) $requests, $secondsLeft);
    }
}

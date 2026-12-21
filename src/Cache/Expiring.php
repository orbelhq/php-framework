<?php

declare(strict_types=1);

namespace Orbel\Cache;

use DateInterval;
use DateTimeImmutable;

/**
 * A stored value and its expiry time, a Unix timestamp (0 for never).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Expiring
{
    public function __construct(public mixed $value, public int $expires) {}

    /**
     * A value stored for this time to live: null for ever, 0 or less for no time at all.
     */
    public static function lasting(mixed $value, int|DateInterval|null $ttl): self
    {
        if ($ttl === null) {
            return new self($value, 0);
        }

        $start = new DateTimeImmutable();
        $now = $start->getTimestamp();
        $seconds = $ttl instanceof DateInterval ? $start->add($ttl)->getTimestamp() - $now : $ttl;

        // A time already past is at least 1, a second of 1970 (0 would mean for ever); the latest is PHP_INT_MAX.
        return new self($value, max(1, $now + min($seconds, PHP_INT_MAX - $now)));
    }

    public function expired(): bool
    {
        return $this->expires !== 0 && $this->expires <= time();
    }
}

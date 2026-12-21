<?php

declare(strict_types=1);

namespace Orbel\Cache;

use DateInterval;
use DateTimeImmutable;
use Throwable;

/**
 * One value of the cache, with its key and its expiry time (0 for never), as a cache file holds it: the XXH128
 * checksum of the serialized entry, then the entry. A damaged file is no entry. The checksum finds a truncated or
 * garbled file; it authenticates nothing, as only the user of the API can write the cache folder.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Entry
{
    /** The length of an XXH128 checksum in hexadecimal. */
    private const int CHECKSUM_LENGTH = 32;

    public function __construct(public string $key, public mixed $value, public int $expires) {}

    /**
     * The entry of a value stored for this time to live: null for ever, 0 or less for no time at all.
     */
    public static function lasting(string $key, mixed $value, int|DateInterval|null $ttl): self
    {
        if ($ttl === null) {
            return new self($key, $value, 0);
        }

        $start = new DateTimeImmutable();
        $now = $start->getTimestamp();
        $seconds = $ttl instanceof DateInterval ? $start->add($ttl)->getTimestamp() - $now : $ttl;

        // A time already past is at least 1, a second of 1970 (0 would mean for ever); the latest is PHP_INT_MAX.
        return new self($key, $value, max(1, $now + min($seconds, PHP_INT_MAX - $now)));
    }

    /**
     * The entry of the contents of a cache file; null when they are damaged, written by 1.1 without their hash, or
     * hold an object that its class no longer accepts after a deploy: any error of `unserialize()` is a damaged file.
     */
    public static function decode(string $contents): ?self
    {
        $serialized = substr($contents, self::CHECKSUM_LENGTH);
        $intact = substr($contents, 0, self::CHECKSUM_LENGTH) === hash('xxh128', $serialized);

        return $intact ? self::unserialized($serialized) : null;
    }

    private static function unserialized(string $serialized): ?self
    {
        try {
            $entry = unserialize($serialized);
        } catch (Throwable) {
            return null;
        }

        return $entry instanceof self ? $entry : null;
    }

    public function encode(): string
    {
        $serialized = serialize($this);

        return hash('xxh128', $serialized) . $serialized;
    }

    public function expired(): bool
    {
        return $this->expires !== 0 && $this->expires <= time();
    }
}

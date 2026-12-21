<?php

declare(strict_types=1);

namespace Orbel\Cache;

use DateInterval;
use Throwable;

/**
 * One value of the cache with its key, as a cache file holds it: the XXH128 checksum of the serialized
 * `[key, value, expires]` list, then that list. A damaged file is no entry. The checksum finds a truncated or garbled
 * file; it authenticates nothing, as only the user of the API can write the cache folder.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Entry
{
    /** The length of an XXH128 checksum in hexadecimal. */
    private const int CHECKSUM_LENGTH = 32;

    public function __construct(public string $key, public Expiring $stored) {}

    /**
     * The entry of a value stored for this time to live: null for ever, 0 or less for no time at all.
     */
    public static function lasting(string $key, mixed $value, int|DateInterval|null $ttl): self
    {
        return new self($key, Expiring::lasting($value, $ttl));
    }

    /**
     * The entry of the contents of a cache file; null when they are damaged, written by 1.x, or hold an object that
     * its class no longer accepts after a deploy: any error of `unserialize()` is a damaged file.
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
            $fields = unserialize($serialized);
        } catch (Throwable) {
            return null;
        }

        return self::listed($fields);
    }

    private static function listed(mixed $fields): ?self
    {
        if (!is_array($fields) || array_keys($fields) !== [0, 1, 2]) {
            return null;
        }

        return self::typed(...$fields);
    }

    private static function typed(mixed $key, mixed $value, mixed $expires): ?self
    {
        return is_string($key) && is_int($expires) ? new self($key, new Expiring($value, $expires)) : null;
    }

    public function encode(): string
    {
        $serialized = serialize([$this->key, $this->stored->value, $this->stored->expires]);

        return hash('xxh128', $serialized) . $serialized;
    }

    public function expired(): bool
    {
        return $this->stored->expired();
    }
}

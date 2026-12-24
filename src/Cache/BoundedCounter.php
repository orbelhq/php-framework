<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Override;

/**
 * Counts in the files of the cache, and takes a bounded number of new keys in each window: a file holds each key, and
 * whoever sends requests chooses the keys. The keys are bounded by family, the first word of their name; a key that the
 * window counts already is counted to its end.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class BoundedCounter implements Counter
{
    /**
     * A file takes a block of 4 KiB on most disks: 40 MiB for a family and a window. The files of the windows that
     * ended stay until the prune, every 5 minutes: 400 MiB for the two families of a limit by the minute, more for a
     * shorter window.
     */
    public const int KEYS = 10_000;

    public function __construct(private Cache $cache) {}

    /**
     * @throws CounterFullException when the key is new and its family is full
     */
    #[Override]
    public function increment(string $key, int $seconds): int
    {
        if (!$this->cache->has($key)) {
            self::admit($this->cache->increment(...), $key, $seconds);
        }

        return $this->cache->increment($key, $seconds);
    }

    /**
     * Counts a new key among those of its family in this window.
     *
     * @param Closure(string, int): int $increment that of the store which holds the keys
     *
     * @throws CounterFullException when the family is full
     */
    public static function admit(Closure $increment, string $key, int $seconds): void
    {
        $family = explode('.', $key, 2)[0];
        $tally = sprintf('orbel.counted.%s.%d.%d', $family, $seconds, intdiv(time(), max($seconds, 1)));

        if ($increment($tally, $seconds) > self::KEYS) {
            throw new CounterFullException(sprintf('The counter has %d keys already.', self::KEYS));
        }
    }
}

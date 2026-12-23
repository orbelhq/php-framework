<?php

declare(strict_types=1);

namespace Orbel\Session;

use Orbel\Cache\Cache;
use Orbel\Cache\CacheException;
use Override;

/**
 * The sessions in the cache of the API, for the workers of one machine.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class CachedSessions implements SessionStore
{
    public function __construct(private Cache $cache) {}

    #[Override]
    public function get(string $key): ?array
    {
        $value = $this->cache->get($key);

        return is_array($value) ? $value : null;
    }

    #[Override]
    public function set(string $key, array $value, int $seconds): void
    {
        $this->cache->set($key, $value, $seconds) || throw new CacheException('The session could not be stored.');
    }

    #[Override]
    public function delete(string $key): bool
    {
        return $this->cache->take($key);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Session;

use Psr\SimpleCache\CacheInterface;

/**
 * Starts, finds and ends sessions. Only a hash of each token is stored, in the cache.
 */
final readonly class Sessions
{
    /**
     * @param int $lifetime seconds a session lasts after it starts
     */
    public function __construct(private CacheInterface $cache, private int $lifetime = 7200) {}

    /**
     * Starts a session, for example after a login. Return its token to the client once.
     *
     * @param array<mixed> $data
     */
    public function start(array $data): Session
    {
        $session = new Session(bin2hex(random_bytes(32)), $data);
        $this->cache->set(self::key($session->token), $data, $this->lifetime);

        return $session;
    }

    public function find(string $token): ?Session
    {
        $data = $token === '' ? null : $this->cache->get(self::key($token));

        if (!is_array($data)) {
            return null;
        }

        return new Session($token, $data);
    }

    /**
     * Ends a session, for example on logout: its token stops working.
     */
    public function end(Session $session): void
    {
        $this->cache->delete(self::key($session->token));
    }

    private static function key(string $token): string
    {
        return 'session.' . hash('sha256', $token);
    }
}

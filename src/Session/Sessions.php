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
     * The `__Host-` prefix binds the cookie to this host, over HTTPS and on every path: no subdomain can set it.
     */
    public const COOKIE = '__Host-orbel_session';

    /**
     * The name of the cookie before 1.2, still read so that signed-in browsers stay signed in; removed in 2.0.
     *
     * @deprecated 1.2 read {@see self::COOKIE}
     */
    public const LEGACY_COOKIE = 'orbel_session';

    /**
     * @param int $lifetime seconds a session lasts after it starts
     * @param bool $cookies whether {@see RequireSession} also reads the token from the session cookie
     *                      (`SESSION_COOKIE`)
     */
    public function __construct(
        private CacheInterface $cache,
        private int $lifetime = 7200,
        public bool $cookies = false,
    ) {}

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
     * Gives the session a new token and ends the old one, for example after a login or a change of password: a token
     * that leaked before stops working. Return the new token, or the new cookie, to the client.
     */
    public function rotate(Session $session): Session
    {
        $this->end($session);

        return $this->start($session->data);
    }

    /**
     * Ends a session, for example on logout: its token stops working.
     */
    public function end(Session $session): void
    {
        $this->cache->delete(self::key($session->token));
    }

    /**
     * The `Set-Cookie` header that gives the session to a browser: `HttpOnly`, `Secure`, `SameSite=Lax`.
     * Without a session, the header removes the cookie, for example on logout.
     */
    public function cookie(?Session $session): string
    {
        return sprintf(
            '%s=%s; Path=/; Max-Age=%d; HttpOnly; Secure; SameSite=Lax',
            self::COOKIE,
            $session === null ? '' : $session->token,
            $session === null ? 0 : $this->lifetime,
        );
    }

    private static function key(string $token): string
    {
        return 'session.' . hash('sha256', $token);
    }
}

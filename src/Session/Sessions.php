<?php

declare(strict_types=1);

namespace Orbel\Session;

use Orbel\Http\HttpException;
use Psr\SimpleCache\CacheInterface;

/**
 * Starts, finds and ends sessions. Only a hash of each token is stored, in the cache.
 */
final readonly class Sessions
{
    /**
     * The `__Host-` prefix binds the cookie to this host, over HTTPS and on every path: no subdomain can set it.
     */
    public const string COOKIE = '__Host-orbel_session';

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
     *
     * @throws HttpException 500 when the cache cannot store it
     */
    public function start(array $data): Session
    {
        $session = new Session(bin2hex(random_bytes(32)), $data);
        $stored = $this->cache->set(self::key($session->token), $data, $this->lifetime);

        return $stored ? $session : throw new HttpException(500, 'The session could not be stored.');
    }

    public function find(string $token): ?Session
    {
        $stored = $token === '' ? null : $this->cache->get(self::key($token));

        if (!is_array($stored)) {
            return null;
        }

        return new Session($token, $stored);
    }

    /**
     * Gives the session a new token and ends the old one, for example after a login or a change of password: a token
     * that leaked before stops working. Return the new token, or the new cookie, to the client. The new session is
     * stored before the old one ends: a failed write keeps the old session. When the old one cannot end, its token
     * keeps working, and the new session, which nobody received, lasts until its lifetime.
     *
     * @throws HttpException 500 when the cache cannot store the new session or end the old one
     */
    public function rotate(Session $session): Session
    {
        $rotated = $this->start($session->data);
        $this->end($session);

        return $rotated;
    }

    /**
     * Ends a session, for example on logout: its token stops working.
     *
     * @throws HttpException 500 when the cache cannot delete it: the token would keep working
     */
    public function end(Session $session): void
    {
        $this->cache->delete(self::key($session->token))
            || throw new HttpException(500, 'The session could not be ended.');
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

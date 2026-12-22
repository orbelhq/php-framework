<?php

declare(strict_types=1);

namespace Orbel\Session;

use Orbel\Cache\Counter;
use Orbel\Http\HttpException;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/**
 * Starts, finds and ends sessions. Only a hash of each token is stored, in the cache.
 */
final class Sessions
{
    /**
     * The `__Host-` prefix binds the cookie to this host, over HTTPS and on every path: no subdomain can set it.
     */
    public const string COOKIE = '__Host-orbel_session';

    private ?Counter $counter = null;

    /**
     * @param int $lifetime seconds a session lasts after it starts
     */
    public function __construct(private readonly CacheInterface $cache, private readonly int $lifetime = 7200) {}

    /**
     * The same sessions, whose tokens are rotated once each, counted by the counter: of two requests that rotate a
     * token at the same time, one gets a session.
     */
    public function counting(Counter $counter): self
    {
        $sessions = clone $this;
        $sessions->counter = $counter;

        return $sessions;
    }

    /**
     * Starts a session, for example after a login. Return its token to the client once.
     *
     * @param array<mixed> $values
     *
     * @throws HttpException 500 when the cache cannot store it
     */
    public function start(array $values): Session
    {
        $session = new Session(bin2hex(random_bytes(32)), $values);
        $stored = $this->cache->set(self::key($session->token), $values, $this->lifetime);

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
     * keeps working until it is rotated again, and the new session, which nobody received, lasts until its lifetime.
     *
     * @throws HttpException 401 when another request has rotated the token, 500 when the cache cannot store the new
     *                       session or end the old one
     * @throws RuntimeException when the counter cannot store its count
     */
    public function rotate(Session $session): Session
    {
        $rotated = $this->start($session->values);
        $first = $this->isFirstRotation($session);

        if (!$first) {
            $this->end($rotated);
        }

        $this->end($session);

        return $first ? $rotated : throw self::invalidToken();
    }

    private function isFirstRotation(Session $session): bool
    {
        $key = self::key($session->token) . '.rotated';

        return $this->counter === null || $this->counter->increment($key, $this->lifetime) === 1;
    }

    /**
     * The `401` of RFC 6750 §3 for a wrong, expired or rotated token: `error="invalid_token"`.
     *
     * @internal
     */
    public static function invalidToken(): HttpException
    {
        $detail = 'The token is invalid or expired.';
        $challenge = sprintf('Bearer error="invalid_token", error_description="%s"', $detail);

        return new HttpException(401, $detail)->headers(['WWW-Authenticate' => $challenge]);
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

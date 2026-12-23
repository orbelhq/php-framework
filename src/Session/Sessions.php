<?php

declare(strict_types=1);

namespace Orbel\Session;

use Orbel\Http\HttpException;
use RuntimeException;

/**
 * Starts, finds and ends the sessions of the clients. Only a hash of each token is stored, in the {@see SessionStore}:
 * a copy of what it holds opens no session.
 */
final readonly class Sessions
{
    /**
     * The `__Host-` prefix binds the cookie to this host, over HTTPS and on every path: no subdomain can set it.
     */
    public const string COOKIE = '__Host-orbel_session';

    private const int DAY = 24 * 60 * 60;

    /** The longest life of a session, that of a cookie in a browser. */
    private const int LONGEST = 400 * self::DAY;

    /**
     * A mark outlives every session that it ended, with a day for the clocks of the servers and the requests in flight.
     * It does not follow `SESSION_LIFETIME`, which a deployment may lower.
     */
    private const int MARK_LIFETIME = self::LONGEST + self::DAY;

    private int $lifetime;

    /**
     * @param int $lifetime seconds a session lasts after it starts, 400 days at most
     */
    public function __construct(private SessionStore $store, int $lifetime = 7200)
    {
        $this->lifetime = min($lifetime, self::LONGEST);
    }

    /**
     * Starts a session of an account, for example after a login. Return its token to the client once.
     *
     * @param string $account what names the user for ever, such as an id: {@see endAll()} ends its sessions
     * @param array<mixed> $values
     *
     * @throws RuntimeException when the store cannot keep it
     */
    public function start(string $account, array $values): Session
    {
        return $this->open(['account' => $account, 'mark' => $this->mark($account), 'values' => $values]);
    }

    /**
     * @param array{account: string, mark: ?string, values: array<mixed>} $stored
     *
     * @throws RuntimeException when the store cannot keep it
     */
    private function open(array $stored): Session
    {
        $token = bin2hex(random_bytes(32));
        $this->store->set(self::key('session', $token), $stored, $this->lifetime);

        return new Session($token, $stored['account'], $stored['values']);
    }

    /**
     * The session of a token, null when it is wrong or expired, or {@see endAll()} ended it.
     *
     * @throws RuntimeException when the store cannot be read
     */
    public function find(string $token): ?Session
    {
        $stored = $this->read($token);

        return $stored === null ? null : new Session($token, $stored['account'], $stored['values']);
    }

    /**
     * @return array{account: string, mark: ?string, values: array<mixed>}|null
     */
    private function read(string $token): ?array
    {
        $stored = $token === '' ? null : $this->store->get(self::key('session', $token));

        return self::isSession($stored) && $this->isCurrent($stored) ? $stored : null;
    }

    /**
     * Whether the value is that of a session: an older version of the API may have stored another one.
     *
     * @param array<mixed>|null $stored
     *
     * @phpstan-assert-if-true array{account: string, mark: ?string, values: array<mixed>} $stored
     */
    private static function isSession(?array $stored): bool
    {
        $types = array_map(get_debug_type(...), $stored ?? []);

        return in_array($types, [
            ['account' => 'string', 'mark' => 'null', 'values' => 'array'],
            ['account' => 'string', 'mark' => 'string', 'values' => 'array'],
        ], true);
    }

    /**
     * The mark of an account outlives the sessions that it ended: an account without one has ended none that could
     * still open.
     *
     * @param array{account: string, mark: ?string, values: array<mixed>} $stored
     */
    private function isCurrent(array $stored): bool
    {
        $current = $this->mark($stored['account']);

        return $current === null || $current === $stored['mark'];
    }

    /**
     * The mark that the last {@see endAll()} gave to the account.
     */
    private function mark(string $account): ?string
    {
        $mark = $this->store->get(self::key('account', $account))['mark'] ?? null;

        return is_string($mark) ? $mark : null;
    }

    /**
     * Gives the session a new token and ends the old one, for example when a user gets more rights: a token that leaked
     * before stops working. Return the new token, or the new cookie, to the client. The account keeps its other
     * sessions. On an error of the store, the old session goes on alone.
     *
     * @throws HttpException 401 when the session has ended, or another request has rotated its token
     * @throws RuntimeException when the store cannot keep the new session or end the old one
     */
    public function rotate(Session $session): Session
    {
        $rotated = $this->open($this->read($session->token) ?? throw self::invalidToken());

        try {
            $this->store->delete(self::key('session', $session->token)) || throw self::invalidToken();
        } catch (RuntimeException $error) {
            $this->end($rotated);

            throw $error;
        }

        return $rotated;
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

        return new HttpException(401, $detail)->withHeaders(['WWW-Authenticate' => $challenge]);
    }

    /**
     * Ends a session, for example on logout: its token stops working.
     *
     * @throws RuntimeException when the store cannot delete it: the token would keep working
     */
    public function end(Session $session): void
    {
        $this->store->delete(self::key('session', $session->token));
    }

    /**
     * Ends every session of an account, for example when its password changes: then start a new one for the client that
     * changed it.
     *
     * @throws RuntimeException when the store cannot be written: the sessions go on
     */
    public function endAll(string $account): void
    {
        $this->store->set(self::key('account', $account), ['mark' => bin2hex(random_bytes(16))], self::MARK_LIFETIME);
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

    private static function key(string $kind, string $text): string
    {
        return $kind . '.' . hash('sha256', $text);
    }
}

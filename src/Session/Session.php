<?php

declare(strict_types=1);

namespace Orbel\Session;

use Orbel\Http\HttpException;

/**
 * A session: its opaque token, sent by the client as `Authorization: Bearer <token>` (or in the session
 * cookie, see {@see Sessions::cookie()}), and its values.
 * A controller behind {@see RequireSession} asks for it by type: `public function me(Session $session)`.
 */
final readonly class Session
{
    /**
     * @param string $account what names the user for ever: `$sessions->endAll($session->account)` ends all of theirs
     * @param array<mixed> $values
     */
    public function __construct(public string $token, public string $account, public array $values) {}

    /**
     * The CSRF token of the session. With the session cookie, every request that changes something
     * sends it in the `X-CSRF-Token` header: return it to the client with the session.
     */
    public function csrf(): string
    {
        return hash_hmac('sha256', 'csrf', $this->token);
    }

    /**
     * An integer that the session was started with: `$service->find($session->int('account_id'))`.
     *
     * @throws HttpException 401 when the session holds none under this name: the client signs in again
     */
    public function int(string $name): int
    {
        $value = $this->values[$name] ?? null;

        return is_int($value) ? $value : throw Sessions::invalidToken();
    }

    /**
     * A text that the session was started with, such as the UUID of an account.
     *
     * @throws HttpException 401 when the session holds none under this name: the client signs in again
     */
    public function string(string $name): string
    {
        $value = $this->values[$name] ?? null;

        return is_string($value) ? $value : throw Sessions::invalidToken();
    }
}

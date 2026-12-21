<?php

declare(strict_types=1);

namespace Orbel\Session;

/**
 * A session: its opaque token, sent by the client as `Authorization: Bearer <token>` (or in the session
 * cookie, see {@see Sessions::cookie()}), and its values.
 * A controller behind {@see RequireSession} asks for it by type: `public function me(Session $session)`.
 */
final readonly class Session
{
    /**
     * @param array<mixed> $values
     */
    public function __construct(public string $token, public array $values) {}

    /**
     * The CSRF token of the session. With the session cookie, every request that changes something
     * sends it in the `X-CSRF-Token` header: return it to the client with the session.
     */
    public function csrf(): string
    {
        return hash_hmac('sha256', 'csrf', $this->token);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }
}

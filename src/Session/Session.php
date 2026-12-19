<?php

declare(strict_types=1);

namespace Orbel\Session;

/**
 * A session: its opaque token, sent by the client as `Authorization: Bearer <token>`, and its data.
 * A controller behind {@see RequireSession} asks for it by type: `public function me(Session $session)`.
 */
final readonly class Session
{
    /**
     * @param array<mixed> $data
     */
    public function __construct(public string $token, public array $data) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }
}

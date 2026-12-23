<?php

declare(strict_types=1);

namespace Orbel\Http;

/**
 * Who sends a request. `requireSession()` gives the account of the session; a middleware that signs clients in another
 * way puts its own in the request, `$request->withAttribute(Actor::class, new Actor("{$tenant}/{$user}"))`, so that the
 * `Idempotency-Key` of a client is never that of another one.
 */
final readonly class Actor
{
    public function __construct(public string $id) {}
}

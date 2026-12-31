<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use Orbel\Security\SessionStart;

/**
 * A first proof that was right, and how it was given.
 *
 * @internal
 */
final readonly class PendingSignIn
{
    public function __construct(public SessionStart $start, public string $method) {}
}

<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

/**
 * How a session is opened.
 *
 * @internal
 */
final readonly class Proof
{
    /** @param ?string $openedBy the action, or the second proof; null when the project asks no second proof (J45) */
    public function __construct(public string $method, public ?string $openedBy) {}
}

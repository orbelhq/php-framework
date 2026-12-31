<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

/**
 * How long a session lasts, and how many one user has.
 *
 * @internal
 */
final readonly class SessionLimits
{
    public function __construct(public int $days, public int $perUser) {}
}

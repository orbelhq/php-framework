<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use DateTimeImmutable;

/** @internal */
final readonly class SignedInUser
{
    /**
     * @param DateTimeImmutable $since when the session was opened
     * @param string $method what opened it, such as `password+mfa`
     */
    public function __construct(
        public string $id,
        public DateTimeImmutable $since,
        public string $method,
    ) {}
}

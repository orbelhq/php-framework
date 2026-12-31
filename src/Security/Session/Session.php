<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use DateTimeImmutable;
use Orbel\Security\SignIn\Proof;

/** @internal */
final readonly class Session
{
    public function __construct(
        public string $userId,
        public Proof $proof,
        public string $deviceName,
        public DateTimeImmutable $requestedAt,
        public DateTimeImmutable $expiresAt,
    ) {}
}

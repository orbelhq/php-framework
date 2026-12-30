<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;

/** @internal */
final readonly class Session
{
    public function __construct(
        public string $userId,
        public string $method,
        public string $deviceName,
        public DateTimeImmutable $requestedAt,
        public DateTimeImmutable $expiresAt,
    ) {}
}

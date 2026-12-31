<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use DateTimeImmutable;
use Orbel\Application\View;

/** @internal */
final readonly class SessionView extends View
{
    public function __construct(
        public SessionId $id,
        public ?string $deviceName,
        public string $method,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $expiresAt,
        public bool $isCurrent,
    ) {}
}

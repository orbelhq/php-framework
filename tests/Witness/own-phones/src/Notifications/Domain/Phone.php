<?php

declare(strict_types=1);

namespace Accounts\Notifications\Domain;

use Orbel\Domain\AggregateRoot;

final class Phone extends AggregateRoot
{
    private function __construct(
        public readonly PhoneId $id,
        public readonly string $userId,
        public readonly string $deviceId,
        public readonly ?string $provider,
    ) {}

    public static function keep(string $userId, string $deviceId, ?string $provider): self
    {
        return new self(PhoneId::new(), $userId, $deviceId, $provider);
    }
}

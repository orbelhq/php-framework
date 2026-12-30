<?php

declare(strict_types=1);

namespace Energy\Meters\Domain;

use DateTimeImmutable;
use Orbel\Domain\AggregateRoot;

final class Reading extends AggregateRoot
{
    private function __construct(
        public readonly ReadingId $id,
        public readonly string $meter,
        public readonly DateTimeImmutable $scheduledFor,
        public readonly string $callerId,
    ) {}

    public static function take(
        string $meter,
        DateTimeImmutable $scheduledFor,
        string $callerId,
    ): self {
        return new self(ReadingId::new(), $meter, $scheduledFor, $callerId);
    }
}

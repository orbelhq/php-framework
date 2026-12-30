<?php

declare(strict_types=1);

namespace Printshop\Archives\Domain;

use Orbel\Domain\AggregateRoot;

final class ArchivedNote extends AggregateRoot
{
    private function __construct(
        public readonly ArchivedNoteId $id,
        public readonly string $orderId,
        public readonly string $text,
    ) {}

    public static function archive(string $orderId, string $text): self
    {
        return new self(ArchivedNoteId::new(), $orderId, $text);
    }
}

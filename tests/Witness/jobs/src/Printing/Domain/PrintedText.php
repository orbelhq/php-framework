<?php

declare(strict_types=1);

namespace Printshop\Printing\Domain;

use Orbel\Domain\AggregateRoot;

final class PrintedText extends AggregateRoot
{
    private function __construct(
        public readonly PrintedTextId $id,
        public readonly PageId $pageId,
        public readonly int $place,
        public readonly string $text,
        public readonly string $callerId,
    ) {}

    /** @param int $place 1 for the first text of the page */
    public static function print(PrintedTextId $id, PageId $pageId, int $place, string $text, string $callerId): self
    {
        return new self($id, $pageId, $place, $text, $callerId);
    }
}

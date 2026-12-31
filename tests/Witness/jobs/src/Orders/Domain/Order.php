<?php

declare(strict_types=1);

namespace Printshop\Orders\Domain;

use Orbel\Domain\AggregateRoot;
use Printshop\Orders\Domain\Events\OrderNoteAdded;

final class Order extends AggregateRoot
{
    private function __construct(public readonly OrderId $id, public private(set) int $noteCount) {}

    public static function place(OrderId $id): self
    {
        return new self($id, 0);
    }

    public function addNote(string $text): void
    {
        $this->noteCount++;
        $this->record(new OrderNoteAdded($this->id, $text, $this->noteCount));
    }
}

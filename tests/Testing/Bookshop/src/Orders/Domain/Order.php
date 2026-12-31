<?php

declare(strict_types=1);

namespace Bookshop\Orders\Domain;

use Bookshop\Orders\Domain\Events\OrderCopied;
use Bookshop\Orders\Domain\Events\OrderPlaced;
use Orbel\Domain\AggregateRoot;
use RuntimeException;

final class Order extends AggregateRoot
{
    private function __construct(
        public readonly OrderId $id,
        public readonly string $buyerId,
        public private(set) string $title,
        public private(set) int $receiptCount,
        public private(set) bool $isArchived,
    ) {}

    public static function place(OrderId $id, string $buyerId, string $title): self
    {
        $order = new self($id, $buyerId, $title, 0, false);
        $order->record(new OrderPlaced($order->id));

        return $order;
    }

    public function rename(string $title): void
    {
        $this->title = $title;
    }

    public function sendReceipt(): void
    {
        if ($this->title === 'Unreadable') {
            throw new RuntimeException('This title cannot be printed.');
        }

        ++$this->receiptCount;
    }

    public function archive(): void
    {
        $this->isArchived = true;
    }

    public function copy(int $copies): void
    {
        if ($copies > 0) {
            $this->record(new OrderCopied($this->id, $copies - 1));
        }
    }
}

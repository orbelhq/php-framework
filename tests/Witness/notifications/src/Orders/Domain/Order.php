<?php

declare(strict_types=1);

namespace Florist\Orders\Domain;

use Florist\Orders\Domain\Events\OrderPaid;
use Florist\Orders\Domain\Events\OrderShipped;
use Orbel\Domain\AggregateRoot;

final class Order extends AggregateRoot
{
    private function __construct(
        public readonly OrderId $id,
        public private(set) ?string $phone,
        public private(set) int $shipmentCount,
    ) {}

    public static function place(OrderId $id, ?string $phone): self
    {
        return new self($id, $phone, 0);
    }

    public function changePhone(?string $phone): void
    {
        $this->phone = $phone;
    }

    public function ship(): void
    {
        ++$this->shipmentCount;
        $this->record(new OrderShipped($this->id));
    }

    public function pay(): void
    {
        $this->record(new OrderPaid($this->id));
    }
}

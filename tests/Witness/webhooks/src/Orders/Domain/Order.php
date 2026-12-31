<?php

declare(strict_types=1);

namespace Market\Orders\Domain;

use Market\Orders\Domain\Errors\OrderNotConfirmed;
use Orbel\Decimal\Decimal;
use Orbel\Domain\AggregateRoot;

final class Order extends AggregateRoot
{
    private function __construct(
        public readonly OrderId $id,
        public private(set) int $paid,
        private bool $isConfirmed,
        public private(set) string $method,
        public private(set) Decimal $tip,
    ) {}

    public static function place(): self
    {
        return new self(OrderId::new(), paid: 0, isConfirmed: false, method: '', tip: new Decimal(0));
    }

    public function confirm(): void
    {
        $this->isConfirmed = true;
    }

    public function receivePayment(int $amount, string $method, Decimal $tip): void
    {
        OrderNotConfirmed::when(!$this->isConfirmed);
        $this->paid += $amount;
        $this->method = $method;
        $this->tip = $tip;
    }
}

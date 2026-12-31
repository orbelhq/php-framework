<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use App\Orders\Domain\Errors\OrderInvalidQuantity;
use Orbel\Domain\ValueObject;

final readonly class OrderLine extends ValueObject
{
    public function __construct(
        public ProductId $productId,
        public string $product,
        public int $quantity,
        public Money $unitPrice,
    ) {
        OrderInvalidQuantity::when($quantity < 1 || $quantity > 100_000);
    }

    public function total(): Money
    {
        return $this->unitPrice->times($this->quantity);
    }
}

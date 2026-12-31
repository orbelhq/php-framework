<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use Orbel\Domain\ValueObject;

final readonly class OrderedProduct extends ValueObject
{
    public function __construct(
        public ProductId $id,
        public string $name,
        public Money $price,
        public bool $isForSale,
    ) {}
}

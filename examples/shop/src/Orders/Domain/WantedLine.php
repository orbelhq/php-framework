<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use Orbel\Domain\ValueObject;

final readonly class WantedLine extends ValueObject
{
    public function __construct(public ProductId $productId, public int $quantity) {}
}

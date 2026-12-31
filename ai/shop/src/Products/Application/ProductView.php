<?php

declare(strict_types=1);

namespace App\Products\Application;

use App\Products\Domain\Price;
use App\Products\Domain\ProductId;
use Orbel\Application\View;

final readonly class ProductView extends View
{
    public function __construct(
        public ProductId $id,
        public string $name,
        public Price $price,
        public bool $isForSale,
        public int $version,
    ) {}
}

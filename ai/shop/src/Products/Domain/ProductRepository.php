<?php

declare(strict_types=1);

namespace App\Products\Domain;

interface ProductRepository
{
    public function getAny(ProductId $id): Product;

    public function save(Product $product): void;
}

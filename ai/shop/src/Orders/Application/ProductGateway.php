<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\OrderedProduct;
use App\Orders\Domain\ProductId;

interface ProductGateway
{
    /**
     * @param list<ProductId> $ids
     * @return list<OrderedProduct>
     */
    public function listProducts(array $ids): array;
}

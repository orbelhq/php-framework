<?php

declare(strict_types=1);

namespace App\Products\Application;

use App\Products\Domain\ProductId;
use Orbel\Application\Caller;

interface ProductQueries
{
    public function getProduct(Caller $caller, ProductId $productId): ProductView;
}

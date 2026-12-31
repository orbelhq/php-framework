<?php

declare(strict_types=1);

namespace App\Products\Application;

use App\Products\Domain\ProductId;
use App\Products\Domain\ProductRepository;
use Orbel\Application\Caller;

final readonly class WithdrawProduct
{
    public function __construct(private ProductRepository $products) {}

    public function run(Caller $caller, ProductId $productId): ProductView
    {
        $product = $this->products->getAny($productId);
        $product->withdraw();
        $this->products->save($product);

        return ProductView::of($product);
    }
}

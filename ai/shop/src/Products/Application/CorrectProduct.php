<?php

declare(strict_types=1);

namespace App\Products\Application;

use App\Products\Domain\ProductId;
use App\Products\Domain\ProductRepository;
use Orbel\Application\Caller;

final readonly class CorrectProduct
{
    public function __construct(private ProductRepository $products) {}

    public function run(Caller $caller, ProductId $productId, CorrectProductInput $input): ProductView
    {
        $product = $this->products->getAny($productId);
        $product->correct($input->name, $input->price);
        $this->products->save($product);

        return ProductView::of($product);
    }
}

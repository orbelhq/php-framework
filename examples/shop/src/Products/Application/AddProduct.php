<?php

declare(strict_types=1);

namespace App\Products\Application;

use App\Products\Domain\Product;
use App\Products\Domain\ProductId;
use App\Products\Domain\ProductRepository;
use Orbel\Application\Caller;

final readonly class AddProduct
{
    public function __construct(private ProductRepository $products) {}

    public function run(Caller $caller, AddProductInput $input): ProductView
    {
        $product = Product::add(ProductId::new(), $input->name, $input->price);
        $this->products->save($product);

        return ProductView::of($product);
    }
}

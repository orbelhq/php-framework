<?php

declare(strict_types=1);

namespace Shop\Orders\Interface;

use Shop\Catalog\Application\ProductRepository;
use Shop\Catalog\ApplicationForm;
use Shop\Catalog\Domain\Product;
use Shop\Catalog\Infrastructure\ProductTable;
use Shop\Catalog\Interface\ProductResource;
use Shop\Catalog\Products;
use Shop\Catalog\SearchInterface\Query;
use Shop\Orders\Application\OrderRepository;

final class OrderController
{
    public function show(Products $products, OrderRepository $orders, ApplicationForm $form, Query $query): string
    {
        $names = $products::class . $orders::class . $form::class . $query::class;

        return $names . Product::class . ProductRepository::class . ProductTable::class . ProductResource::class;
    }
}

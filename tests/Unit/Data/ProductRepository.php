<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Repository;
use Orbel\Tests\Unit\Database\Product;

/**
 * @extends Repository<Product>
 */
final class ProductRepository extends Repository
{
    protected string $model = Product::class;
}

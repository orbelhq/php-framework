<?php

declare(strict_types=1);

namespace App\Products\Infrastructure;

use App\Products\Domain\Product;
use App\Products\Domain\ProductId;
use App\Products\Domain\ProductRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlProductRepository implements ProductRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function getAny(ProductId $id): Product
    {
        return $this->database->get(Product::class, 'FROM products WHERE id = ?', $id);
    }

    #[Override]
    public function save(Product $product): void
    {
        $this->database->save('products', $product);
    }
}

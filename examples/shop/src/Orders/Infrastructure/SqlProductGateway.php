<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Application\ProductGateway;
use App\Orders\Domain\OrderedProduct;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlProductGateway implements ProductGateway
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function listProducts(array $ids): array
    {
        return $this->reads->list(OrderedProduct::class, 'FROM products WHERE id IN (?)', $ids);
    }
}

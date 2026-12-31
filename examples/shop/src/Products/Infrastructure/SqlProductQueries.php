<?php

declare(strict_types=1);

namespace App\Products\Infrastructure;

use App\Products\Application\ProductQueries;
use App\Products\Application\ProductView;
use App\Products\Domain\ProductId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlProductQueries implements ProductQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getProduct(Caller $caller, ProductId $productId): ProductView
    {
        return $this->reads->get(ProductView::class, 'FROM products WHERE id = ?', $productId);
    }
}

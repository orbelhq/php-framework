<?php

declare(strict_types=1);

namespace Shop\Orders\Sales;

use Shop\Billing\Invoice;
use Shop\Catalog\Product;

final class Sale
{
    public function total(Product $product, Invoice $invoice): string
    {
        return $product::class . $invoice::class;
    }
}

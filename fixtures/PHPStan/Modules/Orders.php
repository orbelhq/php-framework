<?php

declare(strict_types=1);

namespace Shop\Orders;

use Shop\Billing\Invoice;
use Shop\Catalog\Product;
use Shop\Shipping\Parcel;
use Vendor\Clock;

final class Orders
{
    public function total(Product $product, Invoice $invoice, Parcel $parcel, Clock $clock): string
    {
        return $product::class . $invoice::class . $parcel::class . $clock::class . Orders::class;
    }
}

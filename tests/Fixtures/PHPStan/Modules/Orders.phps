<?php

declare(strict_types=1);

namespace Shop\Orders;

use Shop\Billing\Invoice;
use Shop\Catalog\Product;
use Shop\Root;
use Shop\Shipping\Parcel;
use Shop\Stray\Interface\StrayResource;
use Shop\Stray\Stray;
use Vendor\Clock;

final class Orders
{
    public function total(Product $product, Invoice $invoice, Parcel $parcel, Clock $clock, Stray $stray): string
    {
        $names = $product::class . $invoice::class . $parcel::class . $clock::class . $stray::class . Root::class;

        return $names . StrayResource::class;
    }
}

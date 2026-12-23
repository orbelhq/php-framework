<?php

declare(strict_types=1);

namespace Shop\Stray;

use Shop\Catalog\Product;
use Shop\Lost\Found;
use Shop\Root;

final class Stray
{
    public function name(Product $product, Found $found): string
    {
        return Stray::class . $product::class . $found::class . Root::class;
    }
}

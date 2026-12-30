<?php

declare(strict_types=1);

namespace Bookshop\Orders\Application;

use Orbel\Validation\Length;

final class PlaceOrderInput
{
    #[Length(1, 200)]
    public string $title;
}

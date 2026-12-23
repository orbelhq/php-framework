<?php

declare(strict_types=1);

namespace Shopping\Cart;

final class Outside
{
    public function name(): string
    {
        return \Shop\Orders\Orders::class;
    }
}

<?php

declare(strict_types=1);

namespace App\Products\Application;

use App\Products\Domain\Price;
use Orbel\Validation\Length;

final class AddProductInput
{
    #[Length(1, 200)]
    public string $name;

    public Price $price;
}

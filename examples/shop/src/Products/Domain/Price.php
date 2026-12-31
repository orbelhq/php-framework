<?php

declare(strict_types=1);

namespace App\Products\Domain;

use App\Products\Domain\Errors\ProductInvalidPrice;
use Orbel\Domain\ValueObject;

/** The amount is in the smallest unit of its currency, such as cents. */
final readonly class Price extends ValueObject
{
    public function __construct(public int $amount, public string $currency)
    {
        ProductInvalidPrice::when($amount < 0 || $amount > 10_000_000_000);
        ProductInvalidPrice::when(preg_match('/\A[A-Z]{3}\z/', $currency) !== 1);
    }
}

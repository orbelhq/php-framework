<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

use Orbel\Domain\ValueObject;
use Witness\Parcels\Domain\Errors\InvalidMoney;

final readonly class Money extends ValueObject
{
    public function __construct(public int $amount, public string $currency)
    {
        InvalidMoney::when($amount < 0 || preg_match('/\A[A-Z]{3}\z/', $currency) !== 1);
    }
}

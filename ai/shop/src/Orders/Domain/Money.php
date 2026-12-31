<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use App\Orders\Domain\Errors\InvalidCurrency;
use App\Orders\Domain\Errors\OrderInvalidAmount;
use App\Orders\Domain\Errors\OrderMixedCurrencies;
use Orbel\Domain\ValueObject;

/** The amount is in the smallest unit of its currency, such as cents. */
final readonly class Money extends ValueObject
{
    public function __construct(public int $amount, public string $currency)
    {
        InvalidCurrency::when(preg_match('/\A[A-Z]{3}\z/', $currency) !== 1);
        OrderInvalidAmount::when($amount < 0 || $amount > 10_000_000_000);
    }

    public function plus(self $other): self
    {
        OrderMixedCurrencies::when($other->currency !== $this->currency);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function times(int $quantity): self
    {
        return new self($this->amount * $quantity, $this->currency);
    }
}

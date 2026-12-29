<?php

declare(strict_types=1);

namespace Witness\Countries\Domain;

use Orbel\Domain\ValueObject;

final readonly class Price extends ValueObject
{
    public function __construct(public int $amount, public string $currency) {}

    public function times(int $quantity): self
    {
        return new self($this->amount * $quantity, $this->currency);
    }
}

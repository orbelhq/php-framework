<?php

declare(strict_types=1);

namespace Witness\Countries\Domain;

use Orbel\Domain\ValueObject;

final readonly class CountryCode extends ValueObject
{
    public function __construct(public string $value)
    {
        CountryCodeInvalid::when(preg_match('/\A[A-Z]{2}\z/', $value) !== 1);
    }

    public function open(): void
    {
        CountryNotFound::when($this->value === 'ZZ');
        CountryClosed::when($this->value === 'XX');
    }
}

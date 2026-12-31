<?php

declare(strict_types=1);

namespace App\Pickups\Domain;

use App\Pickups\Domain\Errors\InvalidPhoneNumber;
use Orbel\Domain\ValueObject;

final readonly class PhoneNumber extends ValueObject
{
    public function __construct(public string $value)
    {
        InvalidPhoneNumber::when(preg_match('/\A\+[1-9]\d{7,14}\z/', $value) !== 1);
    }
}

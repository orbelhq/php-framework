<?php

declare(strict_types=1);

namespace App\Users\Domain;

use App\Users\Domain\Errors\InvalidEmail;
use Orbel\Domain\ValueObject;

final readonly class UserEmail extends ValueObject
{
    public string $value;

    public function __construct(string $value)
    {
        $this->value = mb_strtolower($value);
        InvalidEmail::when(filter_var($this->value, FILTER_VALIDATE_EMAIL) === false);
    }
}

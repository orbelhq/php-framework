<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\ValueObject;

/** A value whose field has another name than what it receives. */
final readonly class GuestEmail extends ValueObject
{
    public string $address;

    public function __construct(string $given)
    {
        $this->address = strtolower($given);
    }
}

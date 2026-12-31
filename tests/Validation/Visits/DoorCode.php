<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\ValueObject;

/** A value that shows nothing. */
final readonly class DoorCode extends ValueObject
{
    public function __construct(private string $digits) {}

    public function opens(string $digits): bool
    {
        return $this->digits === $digits;
    }
}

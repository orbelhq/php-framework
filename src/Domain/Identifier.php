<?php

declare(strict_types=1);

namespace Orbel\Domain;

abstract readonly class Identifier
{
    final public function __construct(public string $value) {}

    /** A UUID of version 7: it begins with the time. Two of the same millisecond have no order. */
    final public static function new(): static
    {
        return new static(Uuid7::next());
    }
}

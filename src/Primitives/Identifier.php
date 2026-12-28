<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

abstract readonly class Identifier
{
    final public function __construct(public string $value) {}

    final public static function new(): static
    {
        return new static(Uuid7::next());
    }
}

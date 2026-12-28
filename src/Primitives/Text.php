<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

abstract readonly class Text
{
    final public function __construct(public string $value)
    {
        static::check($value);
    }

    /** @throws Invalid */
    abstract protected static function check(string $value): void;
}

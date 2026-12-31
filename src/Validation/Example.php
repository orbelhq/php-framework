<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;

/** A value that nobody could guess, shown in the documentation: `#[Example('REF-1')]`. */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class Example
{
    public function __construct(public bool|int|string $value) {}
}

<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use LogicException;

#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class Between
{
    public function __construct(public int $min, public int $max)
    {
        if ($min > $max) {
            throw new LogicException("#[Between({$min}, {$max})] accepts nothing. Write the smallest first (E6).");
        }
    }
}

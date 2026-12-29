<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;
use LogicException;

/** The characters of a text, or the items of a list. */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class Length
{
    public function __construct(public int $min, public int $max)
    {
        if ($min > $max) {
            throw new LogicException("#[Length({$min}, {$max})] accepts nothing. Write the smallest first (E6).");
        }
    }

    /** @internal */
    public function check(int $size, string $unit, FieldPath $path): bool
    {
        if ($size >= $this->min && $size <= $this->max) {
            return true;
        }

        $limits = ['min' => $this->min, 'max' => $this->max];
        $path->refuse('wrong_length', "must have {$this->min} to {$this->max} {$unit}", $limits);

        return false;
    }
}

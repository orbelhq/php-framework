<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Place;
use Override;

/**
 * A finite number, with a fraction or not.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class NumberType implements ValueType
{
    #[Override]
    public function read(mixed $value, Place $place): ?float
    {
        $isNumber = is_numeric($value) && ($place->isText || !is_string($value));
        $number = $isNumber ? (float) $value : NAN;

        return is_finite($number) ? $number : $place->refuse('must be a number');
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => 'number'];
    }
}

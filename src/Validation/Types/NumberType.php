<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Place;
use Override;

/**
 * A finite number, with a fraction or not. One of a query is written as in JSON: `1.5`, neither `+1.5` nor `.5`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class NumberType implements ValueType
{
    private const string WRITTEN = '/^-?(0|[1-9][0-9]*)(\.[0-9]+)?([eE][+-]?[0-9]+)?\z/';

    #[Override]
    public function read(mixed $value, Place $place): ?float
    {
        $number = $place->isText && is_string($value) ? self::written($value) : $value;

        return self::finite($number) ?? $place->refuse('must be a number');
    }

    private static function finite(mixed $number): ?float
    {
        return (is_int($number) || is_float($number)) && is_finite($number) ? (float) $number : null;
    }

    private static function written(string $text): ?float
    {
        return preg_match(self::WRITTEN, $text) === 1 ? (float) $text : null;
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => 'number'];
    }
}

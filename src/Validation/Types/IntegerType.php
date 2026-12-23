<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Place;
use Override;

/**
 * An integer of 64 bits. One of a query has a single writing: `7`, not `07`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class IntegerType implements ValueType
{
    #[Override]
    public function read(mixed $value, Place $place): ?int
    {
        $isWritten = $place->isText && is_string($value) && in_array($value, [(string) (int) $value, '-0'], true);

        return is_int($value) || $isWritten ? (int) $value : $place->refuse('must be an integer');
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => 'integer'];
    }
}

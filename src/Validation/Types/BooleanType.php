<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Place;
use Override;

/**
 * `true` or `false`, written so in a query too.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class BooleanType implements ValueType
{
    private const array WRITTEN = ['true' => true, 'false' => false];

    #[Override]
    public function read(mixed $value, Place $place): ?bool
    {
        $boolean = $place->isText && is_string($value) ? self::WRITTEN[$value] ?? null : $value;

        return is_bool($boolean) ? $boolean : $place->refuse('must be true or false');
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => 'boolean'];
    }
}

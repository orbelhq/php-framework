<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Place;
use Override;

/**
 * A text of valid UTF-8 without a NUL character, which a database would cut or refuse.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class TextType implements ValueType
{
    #[Override]
    public function read(mixed $value, Place $place): ?string
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0")
            ? $value
            : $place->refuse('must be a string');
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => 'string'];
    }
}

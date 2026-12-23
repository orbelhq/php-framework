<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Place;

/**
 * How a value of the input becomes a value of a type of PHP.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
interface ValueType
{
    /**
     * The value in its type; null once the place refused it.
     */
    public function read(mixed $value, Place $place): mixed;

    /**
     * The JSON schema of the type.
     *
     * @return array<string, mixed>
     */
    public function schema(): array;
}

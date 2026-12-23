<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Params;
use Orbel\Validation\ParamsReader;
use Orbel\Validation\Place;
use Override;

/**
 * An object with fields of its own, such as each line of an order.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ParamsType implements ValueType
{
    private ParamsReader $reader;

    /**
     * @param class-string<Params> $class
     */
    public function __construct(string $class)
    {
        $this->reader = new ParamsReader($class);
    }

    #[Override]
    public function read(mixed $value, Place $place): ?Params
    {
        $isObject = is_array($value) && ($value === [] || !array_is_list($value));

        return $isObject ? $this->reader->fill($value, $place) : $place->refuse('must be an object');
    }

    #[Override]
    public function schema(): array
    {
        return $this->reader->schema();
    }
}

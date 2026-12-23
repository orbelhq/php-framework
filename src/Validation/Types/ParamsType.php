<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Params;
use Orbel\Validation\ParamsReader;
use Orbel\Validation\Place;
use Override;
use stdClass;

/**
 * An object with fields of its own, such as each line of an order: that of a JSON body, or an array of PHP with names.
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
        $fields = $value instanceof stdClass ? (array) $value : $value;
        $isObject = is_array($fields) && ($value instanceof stdClass || !array_is_list($fields));

        return $isObject ? $this->reader->fill($fields, $place) : $place->refuse('must be an object');
    }

    #[Override]
    public function schema(): array
    {
        return $this->reader->schema();
    }
}

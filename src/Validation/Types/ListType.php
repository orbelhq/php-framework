<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Place;
use Override;

/**
 * A list whose elements have one type.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ListType implements ValueType
{
    public function __construct(private ValueType $element) {}

    /**
     * @return list<mixed>|null
     */
    #[Override]
    public function read(mixed $value, Place $place): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return $place->refuse('must be an array');
        }

        $read = fn(mixed $element, int $index): mixed => $this->element->read($element, $place->at((string) $index));

        return array_map($read, $value, array_keys($value));
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => 'array', 'items' => $this->element->schema()];
    }
}

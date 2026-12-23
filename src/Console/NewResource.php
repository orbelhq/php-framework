<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * A resource to write: its names, its fields and the version that serves it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class NewResource
{
    /**
     * @param non-empty-list<Property> $properties
     */
    private function __construct(public ResourceNames $names, public array $properties, public int $version) {}

    /**
     * @param list<Property> $properties
     *
     * @throws InvalidArgumentException when it has no field, or twice the same
     */
    public static function of(ResourceNames $names, array $properties, int $version): self
    {
        $fields = array_column($properties, 'name');

        if ($properties === []) {
            throw new InvalidArgumentException('Give it one field or more, such as name:string.');
        }

        return array_unique($fields) === $fields
            ? new self($names, $properties, $version)
            : throw new InvalidArgumentException('Two fields have the same name.');
    }

    /**
     * What to write in a sentence: `/v1/products`.
     */
    public function path(): string
    {
        return sprintf('/v%d/%s', $this->version, $this->names->path);
    }
}

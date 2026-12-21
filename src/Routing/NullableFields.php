<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * Marks as nullable the fields of a response schema that a resource renders as `null` when its model allows it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class NullableFields
{
    /**
     * Adds `null` to the type of each field that the resource renders as `null` when its model allows it.
     *
     * @param array<string, mixed> $schema
     * @param array<array-key, mixed>|null $empty the JSON of the model with its nullable fields at `null`
     *
     * @return array<string, mixed>
     */
    public static function of(array $schema, ?array $empty): array
    {
        $properties = $schema['properties'] ?? null;

        return is_array($properties) ? self::withNullable($schema, $properties, $empty) : $schema;
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<array-key, mixed> $properties
     * @param array<array-key, mixed>|null $empty
     *
     * @return array<string, mixed>
     */
    private static function withNullable(array $schema, array $properties, ?array $empty): array
    {
        return $empty === null
            ? $schema
            : array_replace($schema, ['properties' => self::nullableFields($properties, $empty)]);
    }

    /**
     * @param array<array-key, mixed> $properties
     * @param array<array-key, mixed> $empty
     *
     * @return array<array-key, mixed>
     */
    private static function nullableFields(array $properties, array $empty): array
    {
        $fields = [];

        foreach ($properties as $key => $field) {
            $fields[$key] = self::nullableField($field, array_key_exists($key, $empty) && $empty[$key] === null);
        }

        return $fields;
    }

    private static function nullableField(mixed $field, bool $rendersNull): mixed
    {
        $type = self::typeOf($field);

        return $type !== 'null' && $rendersNull ? ['type' => [$type, 'null']] + (array) $field : $field;
    }

    /**
     * The type of a field of a schema, `null` when it has none.
     */
    private static function typeOf(mixed $field): mixed
    {
        return is_array($field) ? $field['type'] ?? 'null' : 'null';
    }
}

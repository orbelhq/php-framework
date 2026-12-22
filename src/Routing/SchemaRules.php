<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * Reads the JSON schema of a request body as validation rules, the reverse of the OpenAPI document:
 * `orbel make:api` writes the rules of a contract written first.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class SchemaRules
{
    /** JSON schema format => rule */
    private const array FORMATS = [
        'email' => 'email',
        'uri' => 'url',
        'date' => 'date',
        'date-time' => 'datetime',
        'uuid' => 'uuid',
        'binary' => 'file',
    ];

    /** JSON schema type => rule, a nested object being a JSON array of PHP; any other type is a string */
    private const array TYPES = [
        'integer' => 'integer',
        'number' => 'numeric',
        'boolean' => 'boolean',
        'array' => 'array',
        'object' => 'array',
    ];

    /** JSON schema keyword => the rule of its bound, in the order of the rules */
    private const array BOUNDS = [
        'minLength' => 'min',
        'minimum' => 'min',
        'minItems' => 'min',
        'maxLength' => 'max',
        'maximum' => 'max',
        'maxItems' => 'max',
    ];

    /**
     * Turns the JSON schema of a request body back into validation rules, the reverse of the document.
     *
     * @param array<array-key, mixed> $schema `{"type": "object", "properties": {...}, "required": [...]}`
     *
     * @return array<string, string> field => rules, such as `required|email|max:80`
     */
    public static function of(array $schema): array
    {
        $required = self::arrayOf($schema['required'] ?? null);
        $properties = self::arrayOf($schema['properties'] ?? null);
        $rules = array_map(
            static fn(int|string $name, mixed $field): string => self::rulesOf(
                in_array($name, $required, true),
                self::arrayOf($field),
            ),
            array_keys($properties),
            $properties,
        );

        return array_combine(array_map(strval(...), array_keys($properties)), $rules);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function arrayOf(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * @param array<array-key, mixed> $field
     */
    private static function rulesOf(bool $required, array $field): string
    {
        return implode('|', [...$required ? ['required'] : [], ...self::fieldRules($field)]);
    }

    /**
     * @param array<array-key, mixed> $field
     *
     * @return list<string>
     */
    private static function fieldRules(array $field): array
    {
        $types = self::strings($field['type'] ?? 'string');
        $type = array_values(array_diff($types, ['null']))[0] ?? 'string';

        return [
            ...self::nullable($types),
            self::typeRule($type, $field),
            ...self::bounds($field),
            ...self::enum($field),
        ];
    }

    /**
     * @param list<string> $types
     *
     * @return list<string>
     */
    private static function nullable(array $types): array
    {
        return in_array('null', $types, true) ? ['nullable'] : [];
    }

    /**
     * The `min` and `max` rules of the numeric bounds of a field.
     *
     * @param array<array-key, mixed> $field
     *
     * @return list<string>
     */
    private static function bounds(array $field): array
    {
        $rules = array_map(
            static fn(string $key, string $rule): ?string => self::bound($rule, $field[$key] ?? null),
            array_keys(self::BOUNDS),
            self::BOUNDS,
        );

        return array_values(array_filter($rules, is_string(...)));
    }

    private static function bound(string $rule, mixed $value): ?string
    {
        return is_numeric($value) ? $rule . ':' . $value : null;
    }

    /**
     * @param array<array-key, mixed> $field
     *
     * @return list<string>
     */
    private static function enum(array $field): array
    {
        $enum = self::strings($field['enum'] ?? []);

        return $enum === [] ? [] : ['in:' . implode(',', $enum)];
    }

    /** @return list<string> The scalar values of a schema keyword: `"string"` or `["string", "null"]`. */
    private static function strings(mixed $value): array
    {
        $scalars = array_filter((array) $value, static fn(mixed $option): bool => is_scalar($option));

        return array_values(array_map(static fn(mixed $option): string => (string) $option, $scalars));
    }

    /**
     * @param array<array-key, mixed> $field
     */
    private static function typeRule(string $type, array $field): string
    {
        return self::formatRule($field) ?? self::TYPES[$type] ?? 'string';
    }

    /**
     * @param array<array-key, mixed> $field
     */
    private static function formatRule(array $field): ?string
    {
        $format = $field['format'] ?? null;

        return is_string($format) ? self::formatNamed($format) : null;
    }

    private static function formatNamed(string $format): ?string
    {
        return self::FORMATS[$format] ?? null;
    }
}

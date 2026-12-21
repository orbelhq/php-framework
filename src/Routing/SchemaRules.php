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

    /** JSON schema type => rule; any other type is a string */
    private const array TYPES = [
        'integer' => 'integer',
        'number' => 'numeric',
        'boolean' => 'boolean',
        'array' => 'array',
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
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
        $rules = [];

        foreach (is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $name => $field) {
            $parts = in_array($name, $required, true) ? ['required'] : [];
            $rules[(string) $name] = implode('|', [...$parts, ...self::fieldRules(is_array($field) ? $field : [])]);
        }

        return $rules;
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
        $rules = [...in_array('null', $types, true) ? ['nullable'] : [], self::typeRule($type, $field)];
        $bounds = ['min' => ['minLength', 'minimum', 'minItems'], 'max' => ['maxLength', 'maximum', 'maxItems']];

        foreach ($bounds as $rule => $keys) {
            foreach ($keys as $key) {
                $rules = is_numeric($field[$key] ?? null) ? [...$rules, $rule . ':' . $field[$key]] : $rules;
            }
        }

        $enum = self::strings($field['enum'] ?? []);

        return $enum === [] ? $rules : [...$rules, 'in:' . implode(',', $enum)];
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
        $format = $field['format'] ?? null;

        if (is_string($format) && isset(self::FORMATS[$format])) {
            return self::FORMATS[$format];
        }

        return self::TYPES[$type] ?? 'string';
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Validation\ListRules;
use Orbel\Validation\Rule;

/**
 * The JSON schema of the fields of a route, read from their rules: `required|string|max:80` is a required string of
 * 80 characters at most.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class FieldSchema
{
    private const array TYPES = [
        'string' => 'string',
        'email' => 'string',
        'url' => 'string',
        'date' => 'string',
        'datetime' => 'string',
        'uuid' => 'string',
        'integer' => 'integer',
        'numeric' => 'number',
        'boolean' => 'boolean',
        'array' => 'array',
        'file' => 'string',
        'image' => 'string',
        'in' => 'string',
    ];

    /** rule => JSON schema format */
    private const array FORMATS = [
        'email' => 'email',
        'url' => 'uri',
        'date' => 'date',
        'datetime' => 'date-time',
        'uuid' => 'uuid',
        'file' => 'binary',
        'image' => 'binary',
    ];

    /** The keywords that `min` and `max` become, by JSON schema type. */
    private const array BOUNDS = [
        'string' => ['min' => 'minLength', 'max' => 'maxLength'],
        'array' => ['min' => 'minItems', 'max' => 'maxItems'],
        'integer' => ['min' => 'minimum', 'max' => 'maximum'],
        'number' => ['min' => 'minimum', 'max' => 'maximum'],
    ];

    /**
     * The object of the fields, with the object that each element of a list is.
     *
     * @param array<string, string> $rules
     *
     * @return array{type: 'object', properties: array<string, array<string, mixed>>, required?: list<string>}
     */
    public static function body(array $rules): array
    {
        $fields = array_map(self::field(...), ListRules::top($rules));
        $required = array_filter($fields, static fn(array $field): bool => $field['required']);
        $schemas = array_map(static fn(array $field): array => $field['schema'], $fields);

        foreach (ListRules::of($rules) as $list => $elementRules) {
            $schemas[$list]['items'] = self::body($elementRules);
        }

        return ['type' => 'object', 'properties' => $schemas] + self::required(array_keys($required));
    }

    /**
     * Turns `required|string|max:80` into a JSON schema.
     *
     * @return array{required: bool, schema: array<string, mixed>}
     */
    public static function field(string $rule): array
    {
        $rules = self::named($rule);
        $type = self::type($rules);
        $schema = self::typed($type, $rules) + self::format($rules) + self::enum($type, $rules)
            + self::bounds($type, $rules);

        return ['required' => isset($rules['required']), 'schema' => $schema];
    }

    /**
     * @param list<string> $names
     *
     * @return array{required?: list<string>}
     */
    public static function required(array $names): array
    {
        return $names === [] ? [] : ['required' => $names];
    }

    /**
     * The arguments of each rule, by its name, joined by commas.
     *
     * @return array<string, string>
     */
    private static function named(string $rule): array
    {
        $parts = Rule::parse($rule);
        $names = array_map(static fn(Rule $part): string => $part->name, $parts);

        $arguments = array_map(static fn(Rule $part): string => implode(',', $part->arguments), $parts);

        return array_combine($names, $arguments);
    }

    /**
     * @param array<string, string> $rules
     */
    private static function type(array $rules): ?string
    {
        $name = array_find_key(self::TYPES, static fn(string $type, string $name): bool => isset($rules[$name]));

        return $name === null ? null : self::TYPES[$name];
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array{type?: string|list<string>}
     */
    private static function typed(?string $type, array $rules): array
    {
        return $type === null ? [] : ['type' => isset($rules['nullable']) ? [$type, 'null'] : $type];
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array{format?: string}
     */
    private static function format(array $rules): array
    {
        $rule = array_find_key(self::FORMATS, static fn(string $format, string $rule): bool => isset($rules[$rule]));

        return $rule === null ? [] : ['format' => self::FORMATS[$rule]];
    }

    /**
     * The values of `in`, of the type of the field, with the `null` that `nullable` accepts.
     *
     * @param array<string, string> $rules
     *
     * @return array{enum?: list<int|float|string|null>}
     */
    private static function enum(?string $type, array $rules): array
    {
        $null = isset($rules['nullable']) ? [null] : [];

        return isset($rules['in']) ? ['enum' => [...self::values((string) $type, $rules['in']), ...$null]] : [];
    }

    /**
     * @return list<int|float|string>
     */
    private static function values(string $type, string $listed): array
    {
        $values = explode(',', $listed);
        $number = static fn(string $value): int|float|string => is_numeric($value) ? $value + 0 : $value;

        return in_array($type, ['integer', 'number'], true) ? array_map($number, $values) : $values;
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, int|float|string>
     */
    private static function bounds(?string $type, array $rules): array
    {
        return isset($rules['file']) || isset($rules['image']) ? self::fileBounds($rules) : self::limits($type, $rules);
    }

    /**
     * The numeric `min` and `max` of the rules, as the keywords of the type.
     *
     * @param array<string, string> $rules
     *
     * @return array<string, int|float>
     */
    private static function limits(?string $type, array $rules): array
    {
        $numbers = array_filter($rules, is_numeric(...));
        $bounds = [];

        foreach (array_intersect_key(self::BOUNDS[(string) $type] ?? [], $numbers) as $rule => $keyword) {
            $bounds[$keyword] = $numbers[$rule] + 0;
        }

        return $bounds;
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, string>
     */
    private static function fileBounds(array $rules): array
    {
        return isset($rules['max']) ? ['description' => sprintf('At most %s KB', $rules['max'])] : [];
    }
}

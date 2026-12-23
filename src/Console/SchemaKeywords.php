<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * The keywords of the JSON Schema of a field that the code of a resource follows. Any other is refused: a rule is never
 * left out in silence.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class SchemaKeywords
{
    private const array TYPES = ['string', 'integer', 'number', 'boolean', 'array'];

    private const array FORMATS = ['email', 'uri', 'uuid', 'date', 'date-time'];

    private const array BOUNDS = ['minLength', 'maxLength', 'minimum', 'maximum', 'minItems', 'maxItems'];

    /** The keywords that only describe a value, and `items`, which {@see PropertySchema} reads. */
    private const array DESCRIPTIVE = [
        'title', 'description', 'default', 'example', 'examples', 'deprecated', 'readOnly', 'writeOnly', '$comment',
        'nullable', 'items',
    ];

    /**
     * The keywords of a schema, with null written in one way: `nullable`, whatever says it among `anyOf`, the types
     * and the values.
     *
     * @param array<array-key, mixed> $schema with its references followed
     *
     * @return array{type: mixed, enum: list<mixed>, nullable: bool, ...<array-key, mixed>}
     *
     * @throws InvalidArgumentException naming the first keyword that no code would follow
     */
    public static function of(array $schema): array
    {
        $schema = self::withoutChoice($schema) + ['type' => 'missing', 'enum' => [], 'nullable' => false];
        [$types, $values] = [(array) $schema['type'], (array) $schema['enum']];
        $others = self::without($types, 'null');
        $listed = self::without($values, null);
        $isNullable = $schema['nullable'] === true || count($others) + count($listed) < count($types) + count($values);
        $type = count($others) === 1 ? $others[0] : $others;
        $keywords = ['type' => $type, 'enum' => $listed, 'nullable' => $isNullable] + $schema;
        self::check($keywords);

        return $keywords;
    }

    /**
     * @param list<string> $known
     *
     * @throws InvalidArgumentException naming the first keyword that is not known; `x-` starts one that describes
     */
    public static function refuseOthers(mixed $schema, array $known): void
    {
        foreach (is_array($schema) ? $schema : [] as $keyword => $value) {
            if (!in_array($keyword, $known, true) && !str_starts_with((string) $keyword, 'x-')) {
                throw self::refused((string) $keyword, $value);
            }
        }
    }

    public static function refused(string $keyword, mixed $value): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('%s %s is not supported', $keyword, TerminalJson::encode($value)));
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return list<mixed>
     */
    private static function without(array $values, mixed $left): array
    {
        return array_values(array_filter($values, static fn(mixed $value): bool => $value !== $left));
    }

    /**
     * The schema of `anyOf: [schema, {type: null}]`.
     *
     * @param array<array-key, mixed> $schema
     *
     * @return array<array-key, mixed>
     */
    private static function withoutChoice(array $schema): array
    {
        $choices = (array) ($schema['anyOf'] ?? []);
        $others = self::without($choices, ['type' => 'null']);
        $isNullable = count($choices) === 2 && count($others) === 1 && is_array($others[0]);

        return $isNullable ? $others[0] + ['nullable' => true] + array_diff_key($schema, ['anyOf' => true]) : $schema;
    }

    /**
     * @param array<array-key, mixed> $keywords
     */
    private static function check(array $keywords): void
    {
        self::refuseOthers($keywords, ['type', 'format', 'enum', ...self::BOUNDS, ...self::DESCRIPTIVE]);
        $isAccepted = [
            'type' => static fn(mixed $type): bool => in_array($type, self::TYPES, true),
            'format' => static fn(mixed $format): bool => in_array($format, self::FORMATS, true),
            'enum' => static fn(mixed $values): bool => is_array($values) && array_all($values, self::isListed(...)),
            ...array_fill_keys(self::BOUNDS, static fn(mixed $limit): bool => is_int($limit) || is_float($limit)),
        ];

        foreach (array_intersect_key($keywords, $isAccepted) as $keyword => $value) {
            if (!$isAccepted[$keyword]($value)) {
                throw self::refused($keyword, $value);
            }
        }
    }

    private static function isListed(mixed $value): bool
    {
        return is_string($value) || is_int($value);
    }
}

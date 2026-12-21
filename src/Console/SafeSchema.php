<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * Checks the request body of an OpenAPI document before `make:api` writes it as code.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class SafeSchema
{
    /**
     * A field name that can be written as a PHP property and an array key, never as code.
     */
    private const string FIELD = '/^[a-z_][a-z0-9_]*\z/i';

    /**
     * An enum value cannot hold what separates rules (`|`) or values (`,`), nor a control character.
     */
    private const string ENUM_VALUE = '/^[^|,\x00-\x1f\x7f]+\z/';

    private const array BOUNDS = ['minLength', 'minimum', 'minItems', 'maxLength', 'maximum', 'maxItems'];

    /**
     * The schema of a request body, once each field name, enum value and bound is safe to write as code.
     *
     * @param array<array-key, mixed> $schema
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException naming the first field that is not, before any file is written
     */
    public static function checked(string $path, array $schema): array
    {
        foreach (self::arrayAt($schema, 'properties') as $name => $field) {
            self::checkField($path, (string) $name, is_array($field) ? $field : []);
        }

        return $schema;
    }

    /**
     * @param array<array-key, mixed> $field
     */
    private static function checkField(string $path, string $name, array $field): void
    {
        $problems = [self::nameProblem($name), self::enumProblem($field), self::boundProblem($field)];
        $problem = array_find($problems, static fn(?string $problem): bool => $problem !== null);

        if ($problem !== null) {
            throw self::unsafe($path, $name, $problem);
        }
    }

    private static function nameProblem(string $name): ?string
    {
        return preg_match(self::FIELD, $name) === 1 && strtolower($name) !== 'id'
            ? null
            : 'is not a valid field name ([a-z_][a-z0-9_]*, not id)';
    }

    /**
     * @param array<array-key, mixed> $field
     */
    private static function enumProblem(array $field): ?string
    {
        $enum = self::arrayAt($field, 'enum');

        return array_filter($enum, self::isSafeValue(...)) === $enum
            ? null
            : 'has an enum value with |, a comma or a control character';
    }

    /**
     * @param array<array-key, mixed> $field
     */
    private static function boundProblem(array $field): ?string
    {
        $bound = array_find(self::BOUNDS, static fn(string $bound): bool => !self::isNumber($field[$bound] ?? 0));

        return $bound === null ? null : sprintf('has a %s that is not a number', $bound);
    }

    private static function isSafeValue(mixed $value): bool
    {
        return is_scalar($value) && preg_match(self::ENUM_VALUE, (string) $value) === 1;
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value));
    }

    private static function unsafe(string $path, string $field, string $problem): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf(
            'The field %s of POST %s %s: nothing was written.',
            json_encode($field, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $path,
            $problem,
        ));
    }

    /**
     * The array at the key of a JSON object, empty when there is none.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function arrayAt(array $value, string $key): array
    {
        return is_array($value[$key] ?? null) ? $value[$key] : [];
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Validation;

/**
 * Checks the value of a field against its rules, without reading the storage.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class FieldCheck
{
    /** The rules of a type: when one of them fails, `min` and `max` have nothing to measure. */
    private const array TYPE_RULES = ['string', 'integer', 'numeric', 'boolean', 'array', 'file', 'image'];

    /** The formats of a text: one of them that fails on another value says its type is wrong too. */
    private const array TEXT_RULES = ['email', 'url', 'date', 'datetime', 'uuid'];

    /**
     * The messages of each field that fails a rule.
     *
     * @param array<string, mixed> $fields
     * @param array<string, list<Rule>> $rules
     *
     * @return array<string, list<string>>
     */
    public static function errors(array $fields, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $errors[$field] = self::fieldMessages($fields, $field, $fieldRules);
        }

        return array_filter($errors);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<Rule> $rules
     *
     * @return list<string>
     */
    private static function fieldMessages(array $fields, string $field, array $rules): array
    {
        return self::emptyMessages($fields, $field, self::names($rules))
            ?? self::messages($field, self::failures($fields[$field], $rules));
    }

    /**
     * The sentences of the failures of a field.
     *
     * @param array<?string> $failures the end of each message, or null for a rule that passed
     *
     * @return list<string>
     */
    public static function messages(string $field, array $failures): array
    {
        $failed = array_filter($failures, static fn(?string $failure): bool => $failure !== null);

        $message = static fn(string $end): string => sprintf('The %s field %s.', $field, $end);

        return array_values(array_map($message, $failed));
    }

    /**
     * The failure of each rule, by its place, none for `min` and `max` once the value is of the wrong type:
     * `numeric|min:1.5` on a text says only that it must be a number, `email|max:80` on a number that it must be an
     * email address.
     *
     * @param list<Rule> $rules
     *
     * @return array<int, ?string>
     */
    private static function failures(mixed $value, array $rules): array
    {
        $names = self::names($rules);
        $failures = array_map(static fn(Rule $rule): ?string => $rule->check($value), $rules);
        $failed = array_intersect_key($names, array_filter($failures, is_string(...)));
        $mistyped = self::isMistyped($value, $failed);

        return $mistyped ? array_diff_key($failures, array_intersect($names, Size::RULES)) : $failures;
    }

    /**
     * @param list<Rule> $rules
     *
     * @return list<string>
     */
    private static function names(array $rules): array
    {
        return array_map(static fn(Rule $rule): string => $rule->name, $rules);
    }

    /**
     * Whether a failed rule says that the value is of another type: a rule of a type, or a format on no text.
     *
     * @param array<int, string> $failed the names of the failed rules
     */
    private static function isMistyped(mixed $value, array $failed): bool
    {
        $types = is_string($value) ? self::TYPE_RULES : [...self::TYPE_RULES, ...self::TEXT_RULES];

        return array_intersect($failed, $types) !== [];
    }

    /**
     * The messages of a field that is missing, null or an empty required one, or null when its rules must run.
     * An optional field accepts `null` only with `nullable`, and an empty string only when its rules do.
     *
     * @param array<string, mixed> $fields
     * @param list<string> $names
     *
     * @return list<string>|null
     */
    private static function emptyMessages(array $fields, string $field, array $names): ?array
    {
        return self::isRequiredButBlank($fields, $field, $names)
            ? [sprintf('The %s field is required.', $field)]
            : self::nullMessages($fields, $field, $names);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $names
     */
    private static function isRequiredButBlank(array $fields, string $field, array $names): bool
    {
        return in_array('required', $names, true)
            && self::isBlank($fields[$field] ?? null, self::acceptsNull($fields, $field, $names));
    }

    private static function isBlank(mixed $value, bool $acceptsNull): bool
    {
        return $value === '' || ($value === null && !$acceptsNull);
    }

    /**
     * Whether the field is sent, as `null`, and its rules allow it with `nullable`.
     *
     * @param array<string, mixed> $fields
     * @param list<string> $names
     */
    private static function acceptsNull(array $fields, string $field, array $names): bool
    {
        return array_key_exists($field, $fields) && in_array('nullable', $names, true);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $names
     *
     * @return list<string>|null
     */
    private static function nullMessages(array $fields, string $field, array $names): ?array
    {
        return ($fields[$field] ?? null) === null ? self::refusedNull($fields, $field, $names) : null;
    }

    /**
     * A missing optional field passes; a `null` sent for a field without `nullable` does not.
     *
     * @param array<string, mixed> $fields
     * @param list<string> $names
     *
     * @return list<string>
     */
    private static function refusedNull(array $fields, string $field, array $names): array
    {
        return array_key_exists($field, $fields) && !in_array('nullable', $names, true)
            ? [sprintf('The %s field must not be null.', $field)]
            : [];
    }
}

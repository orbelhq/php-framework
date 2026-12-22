<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Closure;
use Orbel\Data\Table;
use Orbel\Http\Input;

/**
 * Validates input against route rules and keeps only the declared fields.
 */
final readonly class Validator
{
    /** The rules that read the storage: `unique:users`, `exists:venues`. */
    private const array STORAGE_RULES = ['unique', 'exists'];

    /** The rules of a type: when one of them fails, `min` and `max` have nothing to measure. */
    private const array TYPE_RULES = ['string', 'integer', 'numeric', 'boolean', 'array', 'file', 'image'];

    /** The formats of a text: one of them that fails on another value says its type is wrong too. */
    private const array TEXT_RULES = ['email', 'url', 'date', 'datetime', 'uuid'];

    /**
     * @param Closure(string): Table $tables the tables that `unique:users` and `exists:venues` read
     */
    public function __construct(private Closure $tables) {}

    /**
     * @param array<mixed> $input
     * @param array<string, string> $rules
     * @param int|null $id the row being updated, which `unique` does not count
     *
     * @throws ValidationException when at least one field is invalid
     */
    public function validate(array $input, array $rules, ?int $id = null): Input
    {
        return $this->inputOf(self::normalized($input, $rules), $rules, $id);
    }

    /**
     * The declared fields that are present, in the order of their rules.
     *
     * @param array<mixed> $fields
     * @param array<string, string> $rules
     *
     * @throws ValidationException when at least one field is invalid
     */
    private function inputOf(array $fields, array $rules, ?int $id): Input
    {
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $errors[$field] = $this->validateField($fields, $field, Rule::parse($fieldRules), $id);
        }

        $errors = array_filter($errors, static fn(array $messages): bool => $messages !== []);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $names = array_keys(array_intersect_key($rules, $fields));

        return new Input(array_combine($names, array_map(static fn(string $name): mixed => $fields[$name], $names)));
    }

    /**
     * The fields with the value of each `lowercase` one in lowercase.
     *
     * @param array<mixed> $fields
     * @param array<string, string> $rules
     *
     * @return array<mixed>
     */
    private static function normalized(array $fields, array $rules): array
    {
        foreach (array_intersect_key($rules, $fields) as $field => $fieldRules) {
            $fields[$field] = Rule::normalize($fields[$field], explode('|', $fieldRules));
        }

        return $fields;
    }

    /**
     * @param array<mixed> $fields
     * @param list<Rule> $rules
     *
     * @return list<string>
     */
    private function validateField(array $fields, string $field, array $rules, ?int $id): array
    {
        $names = self::names($rules);

        return self::emptyMessages($fields, $field, $names)
            ?? $this->valueMessages($field, $fields[$field], $rules, $id);
    }

    /**
     * The messages of a field that holds a value. The storage is only asked about a value that passed every other
     * rule of its field: `unique` and `exists` pass {@see Rule::check()}, which does not read it.
     *
     * @param list<Rule> $rules
     *
     * @return list<string>
     */
    private function valueMessages(string $field, mixed $value, array $rules, ?int $id): array
    {
        $reads = static fn(Rule $rule): bool => in_array($rule->name, self::STORAGE_RULES, true);
        $messages = self::messagesOf($field, self::failures($value, $rules));

        return $messages === [] ? $this->storageMessages(array_filter($rules, $reads), $field, $value, $id) : $messages;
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
     * @param array<Rule> $rules
     *
     * @return list<string>
     */
    private function storageMessages(array $rules, string $field, mixed $value, ?int $id): array
    {
        $check = fn(Rule $rule): ?string => $rule->name === 'unique'
            ? $this->checkUnique($rule, $field, $value, $id)
            : $this->checkExists($rule, $value);

        return self::messagesOf($field, array_map($check, $rules));
    }

    /**
     * @param array<?string> $failures the end of each message, or null for a rule that passed
     *
     * @return list<string>
     */
    private static function messagesOf(string $field, array $failures): array
    {
        $failed = array_filter($failures, static fn(?string $failure): bool => $failure !== null);

        $message = static fn(string $end): string => sprintf('The %s field %s.', $field, $end);

        return array_values(array_map($message, $failed));
    }

    /**
     * The messages of a field that is missing, null or an empty required one, or null when its rules must run.
     * An optional field accepts `null` only with `nullable`, and an empty string only when its rules do.
     *
     * @param array<mixed> $fields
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
     * @param array<mixed> $fields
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
     * @param array<mixed> $fields
     * @param list<string> $names
     */
    private static function acceptsNull(array $fields, string $field, array $names): bool
    {
        return array_key_exists($field, $fields) && in_array('nullable', $names, true);
    }

    /**
     * @param array<mixed> $fields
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
     * @param array<mixed> $fields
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

    private function checkUnique(Rule $rule, string $field, mixed $value, ?int $id): ?string
    {
        return is_scalar($value) ? $this->uniqueMessage($rule, $field, $value, $id) : 'must be a string or a number';
    }

    private function uniqueMessage(Rule $rule, string $field, int|float|string|bool $value, ?int $id): ?string
    {
        $rows = ($this->tables)(self::table($rule))->firstRows(2, [$field => $value]);
        $taken = array_any($rows, static fn(array $row): bool => ($row['id'] ?? null) !== $id);

        return $taken ? 'is already taken' : null;
    }

    /**
     * `exists:venues`: the value is the id of a row of that table, such as the `venue_id` of an event. Give the field
     * `integer` too: a form or a query string only holds text, which `integer` turns into a number.
     */
    private function checkExists(Rule $rule, mixed $value): ?string
    {
        $table = self::table($rule);

        return $this->isRowId($table, $value) ? null : sprintf('must be the id of a row of %s', $table);
    }

    private function isRowId(string $table, mixed $value): bool
    {
        return is_int($value) && $value > 0 && ($this->tables)($table)->find($value) !== null;
    }

    /**
     * The table of `unique:users` or `exists:venues`.
     */
    private static function table(Rule $rule): string
    {
        return $rule->arguments[0] ?? '';
    }
}

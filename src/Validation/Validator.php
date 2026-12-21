<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Closure;
use Orbel\Data\Table;
use Orbel\Http\Input;
use Orbel\Http\Page;

/**
 * Validates input against route rules and keeps only the declared fields.
 */
final readonly class Validator
{
    /** The rules that read the storage: `unique:users`, `exists:venues`. */
    private const array STORAGE_RULES = ['unique', 'exists'];

    /**
     * @param (Closure(string): Table)|null $tables the tables that `unique:users` and `exists:venues` read
     */
    public function __construct(private ?Closure $tables = null) {}

    /**
     * @param array<mixed> $data
     * @param array<string, string> $rules
     * @param int|null $id the row being updated, which `unique` does not count
     *
     * @throws ValidationException when at least one field is invalid
     */
    public function validate(array $data, array $rules, ?int $id = null): Input
    {
        $errors = [];
        $valid = [];

        foreach ($rules as $field => $fieldRules) {
            if (array_key_exists($field, $data)) {
                $data[$field] = Rule::normalize($data[$field], explode('|', $fieldRules));
            }

            $messages = $this->validateField($data, $field, Rule::parse($fieldRules), $id);

            if ($messages !== []) {
                $errors[$field] = $messages;
            } elseif (array_key_exists($field, $data)) {
                $valid[$field] = $data[$field];
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return new Input($valid);
    }

    /**
     * @param array<mixed> $data
     * @param list<Rule> $rules
     *
     * @return list<string>
     */
    private function validateField(array $data, string $field, array $rules, ?int $id): array
    {
        $names = array_map(static fn(Rule $rule): string => $rule->name, $rules);
        $value = $data[$field] ?? null;
        $empty = $this->emptyMessages($data, $field, $names);

        if ($empty !== null) {
            return $empty;
        }

        $messages = [];
        $stored = [];

        foreach ($rules as $rule) {
            $reads = in_array($rule->name, self::STORAGE_RULES, true);
            $message = $reads ? null : $rule->check($value);
            $stored = $reads ? [...$stored, $rule] : $stored;
            $messages = $message === null ? $messages : [...$messages, sprintf('The %s field %s.', $field, $message)];
        }

        // The storage is only asked about a value that passed every other rule of its field.
        return $messages === [] ? $this->storageMessages($stored, $field, $value, $id) : $messages;
    }

    /**
     * @param list<Rule> $rules
     *
     * @return list<string>
     */
    private function storageMessages(array $rules, string $field, mixed $value, ?int $id): array
    {
        $messages = [];

        foreach ($rules as $rule) {
            $message = $rule->name === 'unique'
                ? $this->checkUnique($rule, $field, $value, $id)
                : $this->checkExists($rule, $value);
            $messages = $message === null ? $messages : [...$messages, sprintf('The %s field %s.', $field, $message)];
        }

        return $messages;
    }

    /**
     * The messages of a field that is missing, null or an empty required one, or null when its rules must run.
     * An optional field accepts `null` only with `nullable`, and an empty string only when its rules do.
     *
     * @param array<mixed> $data
     * @param list<string> $names
     *
     * @return list<string>|null
     */
    private function emptyMessages(array $data, string $field, array $names): ?array
    {
        $value = $data[$field] ?? null;
        $nullable = array_key_exists($field, $data) && in_array('nullable', $names, true);

        if ((($value === null && !$nullable) || $value === '') && in_array('required', $names, true)) {
            return [sprintf('The %s field is required.', $field)];
        }

        if ($value !== null) {
            return null;
        }

        return array_key_exists($field, $data) && !$nullable ? [sprintf('The %s field must not be null.', $field)] : [];
    }

    private function checkUnique(Rule $rule, string $field, mixed $value, ?int $id): ?string
    {
        if (!is_scalar($value)) {
            return 'must be a string or a number';
        }

        if ($this->tables === null) {
            return null;
        }

        $rows = ($this->tables)($rule->arguments[0] ?? '')->paginate(new Page(1, 2), [$field => $value])->items;
        $others = array_filter($rows, static fn(array $row): bool => ($row['id'] ?? null) !== $id);

        return $others === [] ? null : 'is already taken';
    }

    /**
     * `exists:venues`: the value is the id of a row of that table, such as the `venue_id` of an event. Give the field
     * `integer` too: a form or a query string only holds text, which `integer` turns into a number.
     */
    private function checkExists(Rule $rule, mixed $value): ?string
    {
        $table = $rule->arguments[0] ?? '';

        if ($this->tables === null) {
            return null;
        }

        $found = is_int($value) && $value > 0 && ($this->tables)($table)->find($value) !== null;

        return $found ? null : sprintf('must be the id of a row of %s', $table);
    }
}

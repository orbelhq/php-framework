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
    /**
     * @param (Closure(string): Table)|null $tables the tables that `unique:users` reads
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
        $present = array_key_exists($field, $data);
        $value = $data[$field] ?? null;

        if (!$present || $value === null || $value === '') {
            return $this->missingMessage($names, $field, $present, $value);
        }

        $messages = [];

        foreach ($rules as $rule) {
            $message = $rule->name === 'unique' ? $this->checkUnique($rule, $field, $value, $id) : $rule->check($value);

            if ($message !== null) {
                $messages[] = sprintf('The %s field %s.', $field, $message);
            }
        }

        return $messages;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function missingMessage(array $names, string $field, bool $present, mixed $value): array
    {
        $nullAllowed = $value === null && $present && in_array('nullable', $names, true);

        if (in_array('required', $names, true) && !$nullAllowed) {
            return [sprintf('The %s field is required.', $field)];
        }

        return [];
    }

    private function checkUnique(Rule $rule, string $field, mixed $value, ?int $id): ?string
    {
        if ($this->tables === null) {
            return null;
        }

        $rows = ($this->tables)($rule->arguments[0] ?? '')->paginate(new Page(1, 2), [$field => $value])->items;
        $others = array_filter($rows, static fn(array $row): bool => ($row['id'] ?? null) !== $id);

        return $others === [] ? null : 'is already taken';
    }
}

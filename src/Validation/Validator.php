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
        $fields = self::declared($input, $rules);
        $errors = $this->errors($fields, array_map(Rule::parse(...), $rules), $id);

        return $errors === [] ? new Input($fields) : throw new ValidationException($errors);
    }

    /**
     * The declared fields that are present, in the order of their rules, those of the elements of a list too.
     *
     * @param array<mixed> $input
     * @param array<string, string> $rules
     *
     * @return array<string, mixed>
     */
    private static function declared(array $input, array $rules): array
    {
        $fields = self::normalized($input, ListRules::top($rules));

        foreach (array_intersect_key(ListRules::of($rules), $fields) as $list => $elementRules) {
            $fields[$list] = self::elements($fields[$list], $elementRules);
        }

        return $fields;
    }

    /**
     * @param array<string, string> $rules the rules of the fields of each element
     */
    private static function elements(mixed $list, array $rules): mixed
    {
        $element = static fn(mixed $element): mixed => ListElements::isObject($element)
            ? self::normalized($element, $rules)
            : $element;

        return is_array($list) ? array_map($element, $list) : $list;
    }

    /**
     * The fields of the rules that are present, each `lowercase` one in lowercase.
     *
     * @param array<mixed> $input
     * @param array<string, string> $rules
     *
     * @return array<string, mixed>
     */
    private static function normalized(array $input, array $rules): array
    {
        $fields = [];

        foreach (array_intersect_key($rules, $input) as $field => $fieldRules) {
            $fields[$field] = Rule::normalize($input[$field], explode('|', $fieldRules));
        }

        return $fields;
    }

    /**
     * The messages of each field that fails. The elements of a list are only checked once the list itself passes, so
     * its `max` bounds them, and the storage is only asked about a value that passed every other rule of its field.
     *
     * @param array<string, mixed> $fields
     * @param array<string, list<Rule>> $rules
     *
     * @return array<string, list<string>>
     */
    private function errors(array $fields, array $rules, ?int $id): array
    {
        $top = ListRules::top($rules);
        $errors = FieldCheck::errors($fields, $top);
        $lists = new ListElements($fields, array_diff_key(ListRules::of($rules), $errors));
        [$values, $elementRules] = [$lists->values(), $lists->rules()];
        $errors = [...$errors, ...$lists->misshapen(), ...FieldCheck::errors($values, $elementRules)];
        $rules = $top + $elementRules;
        $stored = new StorageRules($this->tables)->errors($fields + $values, array_diff_key($rules, $errors), $id);

        return self::inOrder($rules, [...$errors, ...$stored]);
    }

    /**
     * The errors in the order of the rules, then those of an element that is no object.
     *
     * @param array<string, list<Rule>> $rules
     * @param array<string, list<string>> $errors
     *
     * @return array<string, list<string>>
     */
    private static function inOrder(array $rules, array $errors): array
    {
        return array_filter([...array_map(static fn(): array => [], $rules), ...$errors]);
    }
}

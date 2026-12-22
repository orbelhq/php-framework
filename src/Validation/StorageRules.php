<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Closure;
use Orbel\Data\Table;

/**
 * The rules that read the storage: `unique:users`, and `exists:venues`, which reads each table once for all the fields.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class StorageRules
{
    private const array NAMES = ['unique', 'exists'];

    /**
     * @param Closure(string): Table $tables
     */
    public function __construct(private Closure $tables) {}

    /**
     * The messages of each field that fails one of these rules; a field that is missing or null has none.
     *
     * @param array<string, mixed> $fields
     * @param array<string, list<Rule>> $rules
     * @param int|null $id the row being updated, which `unique` does not count
     *
     * @return array<string, list<string>>
     */
    public function errors(array $fields, array $rules, ?int $id): array
    {
        $asked = self::asked($fields, $rules);
        $rows = $this->rows($fields, $asked);
        $errors = [];

        foreach ($asked as $field => $fieldRules) {
            $check = fn(Rule $rule): ?string => $rule->name === 'unique'
                ? $this->checkUnique($rule, $field, $fields[$field], $id)
                : self::checkExists($rule, $fields[$field], $rows);
            $errors[$field] = FieldCheck::messages($field, array_map($check, $fieldRules));
        }

        return array_filter($errors);
    }

    /**
     * The rules of each field that read the storage, for the fields that hold a value.
     *
     * @param array<string, mixed> $fields
     * @param array<string, list<Rule>> $rules
     *
     * @return array<string, non-empty-array<Rule>>
     */
    private static function asked(array $fields, array $rules): array
    {
        $sent = array_filter($fields, static fn(mixed $value): bool => $value !== null);

        return array_filter(array_map(self::storageRules(...), array_intersect_key($rules, $sent)));
    }

    /**
     * @param list<Rule> $rules
     *
     * @return array<Rule>
     */
    private static function storageRules(array $rules): array
    {
        return array_filter($rules, static fn(Rule $rule): bool => in_array($rule->name, self::NAMES, true));
    }

    /**
     * The rows that the `exists` rules name, in one read of each table.
     *
     * @param array<string, mixed> $fields
     * @param array<string, non-empty-array<Rule>> $asked
     *
     * @return array<string, array<int, array<array-key, mixed>>> table => id => row
     */
    private function rows(array $fields, array $asked): array
    {
        $named = array_map(self::namedTables(...), $asked);
        $rows = [];

        foreach (array_unique(array_merge([], ...array_values($named))) as $table) {
            $rows[$table] = $this->rowsOf($table, self::idsOf($table, $fields, $named));
        }

        return $rows;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<array-key, mixed>>
     */
    private function rowsOf(string $table, array $ids): array
    {
        return $ids === [] ? [] : ($this->tables)($table)->findMany($ids);
    }

    /**
     * The ids that the fields give for a table, once each.
     *
     * @param array<string, mixed> $fields
     * @param array<string, list<string>> $named field => tables
     *
     * @return list<int>
     */
    private static function idsOf(string $table, array $fields, array $named): array
    {
        $names = static fn(array $tables): bool => in_array($table, $tables, true);
        $ids = array_filter(array_intersect_key($fields, array_filter($named, $names)), self::isId(...));

        return array_values(array_unique($ids));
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
     *
     * @param array<string, array<int, array<array-key, mixed>>> $rows table => id => row
     */
    private static function checkExists(Rule $rule, mixed $value, array $rows): ?string
    {
        $table = self::table($rule);

        return is_int($value) && isset($rows[$table][$value])
            ? null
            : sprintf('must be the id of a row of %s', $table);
    }

    /**
     * @phpstan-assert-if-true int $value
     */
    private static function isId(mixed $value): bool
    {
        return is_int($value) && $value > 0;
    }

    /**
     * The tables of the `exists` rules of a field.
     *
     * @param array<Rule> $rules
     *
     * @return list<string>
     */
    private static function namedTables(array $rules): array
    {
        $exists = array_filter($rules, static fn(Rule $rule): bool => $rule->name === 'exists');

        return array_values(array_map(self::table(...), $exists));
    }

    /**
     * The table of `unique:users` or `exists:venues`.
     */
    private static function table(Rule $rule): string
    {
        return $rule->arguments[0] ?? '';
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use DateTimeImmutable;
use DateTimeZone;
use Orbel\Decimal\Decimal;
use Orbel\Persistence\Statement\StoredDecimal;
use UnexpectedValueException;

final readonly class Row
{
    /**
     * @internal
     * @param array<mixed> $values
     */
    public function __construct(private array $values) {}

    public function isEmpty(string $column): bool
    {
        return $this->value($column) === null;
    }

    public function text(string $column): string
    {
        $value = $this->value($column);

        return is_string($value) ? $value : throw self::refusal($column, 'a text');
    }

    public function integer(string $column): int
    {
        $value = $this->value($column);
        // MySQL and PostgreSQL give the sum of whole numbers as a text.
        $number = is_string($value) && (string) (int) $value === $value ? (int) $value : $value;

        return is_int($number) ? $number : throw self::refusal($column, 'a whole number');
    }

    /** MySQL and SQLite keep true and false as 1 and 0. */
    public function boolean(string $column): bool
    {
        $value = $this->value($column);

        if (!in_array($value, [true, false, 0, 1], true)) {
            throw self::refusal($column, 'true or false');
        }

        return (bool) $value;
    }

    public function time(string $column): DateTimeImmutable
    {
        $text = $this->text($column);

        // PHP would read an empty text, or `now`, as this moment.
        return preg_match('/\A\d{4}-\d\d-\d\d/', $text) === 1
            ? new DateTimeImmutable($text, new DateTimeZone('UTC'))
            : throw self::refusal($column, 'a time');
    }

    /** For a column that stores a `Decimal`, or for its sum. A count is an `integer()`. */
    public function decimal(string $column): Decimal
    {
        return StoredDecimal::read($this->integer($column));
    }

    /** @internal */
    public function textOrInteger(string $column): int|string
    {
        $value = $this->scalar($column);

        return is_bool($value) ? throw self::refusal($column, 'a text or a whole number') : $value;
    }

    /** @internal */
    public function scalar(string $column): bool|int|string
    {
        $value = $this->value($column);

        return is_scalar($value) && !is_float($value) ? $value : throw self::refusal($column, 'a simple value');
    }

    private function value(string $column): mixed
    {
        if (!array_key_exists($column, $this->values)) {
            throw new UnexpectedValueException("The column {$column} was not read.");
        }

        return $this->values[$column];
    }

    private static function refusal(string $column, string $expected): UnexpectedValueException
    {
        return new UnexpectedValueException("The column {$column} is not {$expected}.");
    }
}

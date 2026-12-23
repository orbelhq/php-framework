<?php

declare(strict_types=1);

namespace Orbel\Database;

use PDOException;

/**
 * What SQLite, PostgreSQL and MySQL each write and say in their own way. The value is the name of the PDO driver.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
enum Dialect: string
{
    case Sqlite = 'sqlite';
    case Postgres = 'pgsql';
    case Mysql = 'mysql';

    /**
     * No connection, too many of them, a deadlock, or a lock that another one holds for too long: nothing changed. The
     * state of the error, with the code of the driver after `HY000`, which names no state.
     */
    private const array BUSY = [
        'sqlite' => ['HY000/5'],
        'pgsql' => ['08006', '08004', '40001', '40P01', '53300', '55P03', '57P03'],
        'mysql' => ['08004', '40001', 'HY000/2002', 'HY000/1040', 'HY000/1205'],
    ];

    /** The connection broke, or the server stopped, before the answer. */
    private const array LOST = [
        'sqlite' => [],
        'pgsql' => ['57P01', '57P02', 'HY000/7'],
        'mysql' => ['HY000/2006', 'HY000/2013'],
    ];

    /**
     * A plain name, quoted so that `order` or `group` is a name like another. SQLite reads a name between `"` that no
     * column has as a text, and hides the mistake: it takes the quotes of MySQL.
     */
    public function quote(string $name): string
    {
        $quote = $this === self::Postgres ? '"' : '`';

        return $quote . $name . $quote;
    }

    /**
     * The column of an id that the table numbers.
     */
    public function idType(): string
    {
        return match ($this) {
            self::Sqlite => 'INTEGER PRIMARY KEY AUTOINCREMENT',
            self::Postgres => 'BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY',
            self::Mysql => 'BIGINT AUTO_INCREMENT PRIMARY KEY',
        };
    }

    /**
     * The type of a date with its time.
     */
    public function timeType(): string
    {
        return match ($this) {
            self::Sqlite => 'TEXT',
            self::Postgres => 'TIMESTAMPTZ',
            self::Mysql => 'DATETIME(3)',
        };
    }

    /**
     * The end of an `INSERT` whose `id` a row may have already: that row takes the values bound after those of the
     * `INSERT`, one for each column, or stays as it is when there is none.
     */
    public function upsert(string ...$columns): string
    {
        $changes = implode(', ', array_map(static fn(string $column): string => $column . ' = ?', $columns));

        return match (true) {
            $this === self::Mysql => 'ON DUPLICATE KEY UPDATE ' . ($changes === '' ? 'id = id' : $changes),
            $changes === '' => 'ON CONFLICT (id) DO NOTHING',
            default => 'ON CONFLICT (id) DO UPDATE SET ' . $changes,
        };
    }

    /**
     * Whether the statement did nothing, and can be sent again.
     */
    public function isBusy(PDOException $error): bool
    {
        return in_array(self::state($error), self::BUSY[$this->value], true);
    }

    /**
     * Whether nobody knows what the statement did.
     */
    public function isLost(PDOException $error): bool
    {
        return in_array(self::state($error), self::LOST[$this->value], true);
    }

    /**
     * Whether another row has the value of a unique column.
     */
    public function isTaken(PDOException $error): bool
    {
        return match ($this) {
            self::Sqlite => str_contains($error->getMessage(), 'UNIQUE constraint failed'),
            self::Postgres => self::state($error) === '23505',
            self::Mysql => self::code($error) === '1062',
        };
    }

    /**
     * Whether a foreign key refuses the change.
     */
    public function isLinked(PDOException $error): bool
    {
        return match ($this) {
            self::Sqlite => str_contains($error->getMessage(), 'FOREIGN KEY constraint failed'),
            self::Postgres => self::state($error) === '23503',
            self::Mysql => in_array(self::code($error), ['1451', '1452'], true),
        };
    }

    /**
     * The standard state of the error; `HY000`, which names none, with the code of the driver.
     */
    private static function state(PDOException $error): string
    {
        $state = self::part($error, 0);

        return $state === 'HY000' ? $state . '/' . self::code($error) : $state;
    }

    private static function code(PDOException $error): string
    {
        return self::part($error, 1);
    }

    private static function part(PDOException $error, int $position): string
    {
        $part = $error->errorInfo[$position] ?? '';

        return is_scalar($part) ? (string) $part : '';
    }
}

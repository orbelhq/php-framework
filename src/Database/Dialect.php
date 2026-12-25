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

    /** The server answers, and refuses the user, the password, the database or the encryption of `DATABASE_URL`. */
    private const array REFUSED = [
        'sqlite' => ['HY000/14'],
        'pgsql' => [],
        'mysql' => ['HY000/1044', 'HY000/1045', 'HY000/1049', 'HY000/1130', 'HY000/1698', 'HY000/2026'],
    ];

    /**
     * The same, where the state is that of a server that is down. A host without an address is down: Docker forgets the
     * name of a container that stops.
     */
    private const string REFUSAL = '/authentication failed|(role|database) ".*" does not exist|no pg_hba\.conf entry'
        . '|no password supplied|does not support SSL|certificate/';

    /** The database stopped a statement that ran for longer than its limit. */
    private const array STOPPED = [
        'sqlite' => [],
        'pgsql' => ['57014'],
        'mysql' => ['HY000/3024'],
    ];

    /** The server takes no write, or not in this transaction. The code 1290 of MySQL also names its other options. */
    private const array READ_ONLY = [
        'sqlite' => [],
        'pgsql' => ['25006'],
        'mysql' => ['25006', 'HY000/1290', 'HY000/1836'],
    ];

    /** The connection broke, or the server stopped, before the answer. */
    private const array LOST = [
        'sqlite' => [],
        'pgsql' => ['57P01', '57P02', 'HY000/7'],
        'mysql' => ['HY000/2006', 'HY000/2013'],
    ];

    /**
     * The query of the script that drops all that the open database holds. On SQLite, the views go first, then the
     * virtual tables, which take their own tables with them; the script is one transaction, so that an API that runs
     * meanwhile sees the tables before it or none.
     */
    private const array ERASER = [
        'sqlite' => <<<'SQL'
            SELECT 'PRAGMA foreign_keys = OFF; BEGIN IMMEDIATE; ' || coalesce(group_concat(statement, ' '), '')
                || ' COMMIT; PRAGMA foreign_keys = ON;' AS script
            FROM (
                SELECT 'DROP ' || type || ' IF EXISTS "' || replace(name, '"', '""') || '";' AS statement
                FROM sqlite_master WHERE type IN ('table', 'view') AND substr(name, 1, 7) <> 'sqlite_'
                ORDER BY type = 'table', sql NOT LIKE 'CREATE VIRTUAL%'
            )
            SQL,
        'pgsql' => "SELECT format('DROP SCHEMA %1\$I CASCADE; CREATE SCHEMA %1\$I', current_schema()) AS script",
        'mysql' => <<<'SQL'
            SELECT REPLACE('DROP DATABASE `?`; CREATE DATABASE `?`; USE `?`', '?', REPLACE(DATABASE(), '`', '``'))
                AS script
            SQL,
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
     * The query whose only row holds, as `script`, what erases the open database.
     */
    public function eraser(): string
    {
        return self::ERASER[$this->value];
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
     * The statement that stops the next ones of the session after these seconds, or null when the database has none.
     * MySQL stops a `SELECT`, and the wait of a change for a row, but not a change that runs. MariaDB, which has
     * no `max_execution_time`, skips the comment.
     */
    public function limit(int $seconds): ?string
    {
        return match ($this) {
            self::Sqlite => null,
            self::Postgres => sprintf('SET statement_timeout = %d', $seconds * 1000),
            self::Mysql => sprintf(
                'SET SESSION innodb_lock_wait_timeout = %d /*!50708 , max_execution_time = %d */',
                $seconds,
                $seconds * 1000,
            ),
        };
    }

    /**
     * The end of an `INSERT` whose `id` a row may have already: that row takes the values bound after those of the
     * `INSERT`, one for each column, or stays as it is when there is none.
     */
    public function upsert(string ...$columns): string
    {
        return $this->upsertAs(array_fill_keys($columns, '?'));
    }

    /**
     * The same end, where the row takes what each SQL gives. MySQL runs them in order: the next ones read the new value
     * of the first columns.
     *
     * @param array<array-key, string> $changes the SQL of the new value, by column
     */
    public function upsertAs(array $changes): string
    {
        $set = implode(', ', array_map(
            static fn(int|string $column, string $sql): string => $column . ' = ' . $sql,
            array_keys($changes),
            $changes,
        ));

        return match (true) {
            $this === self::Mysql => 'ON DUPLICATE KEY UPDATE ' . ($set === '' ? 'id = id' : $set),
            $set === '' => 'ON CONFLICT (id) DO NOTHING',
            default => 'ON CONFLICT (id) DO UPDATE SET ' . $set,
        };
    }

    /**
     * Whether the statement did nothing, and can be sent again.
     */
    public function isBusy(PDOException $error): bool
    {
        return in_array(self::state($error), self::BUSY[$this->value], true) || $this->isReadOnly($error);
    }

    /**
     * Whether no connection can open until someone changes `DATABASE_URL`, or the server.
     */
    public function isRefused(PDOException $error): bool
    {
        $state = self::state($error);

        return in_array($state, self::REFUSED[$this->value], true)
            || in_array($state, ['08006', 'HY000/2002'], true) && preg_match(self::REFUSAL, $error->getMessage()) === 1;
    }

    /**
     * Whether the statement names a column that no table of its own has.
     */
    public function isUnknownColumn(PDOException $error): bool
    {
        return match ($this) {
            self::Sqlite => str_contains($error->getMessage(), 'no such column'),
            self::Postgres => self::state($error) === '42703',
            self::Mysql => self::code($error) === '1054',
        };
    }

    /**
     * Whether the statement ran for longer than its {@see limit()}: sent again at once, it would again.
     */
    public function isStopped(PDOException $error): bool
    {
        return in_array(self::state($error), self::STOPPED[$this->value], true);
    }

    /**
     * Whether the server refused a statement that writes, and did nothing.
     */
    public function isReadOnly(PDOException $error): bool
    {
        $state = self::state($error);

        return in_array($state, self::READ_ONLY[$this->value], true)
            && ($state !== 'HY000/1290' || preg_match('/read[-_]only/', $error->getMessage()) === 1);
    }

    /**
     * The query whose only value is 1 while the server takes writes, and 0 while it refuses them.
     */
    public function writableQuery(): string
    {
        return match ($this) {
            self::Sqlite => 'SELECT 1',
            self::Postgres => "SELECT CASE current_setting('transaction_read_only') WHEN 'off' THEN 1 ELSE 0 END",
            self::Mysql => 'SELECT NOT (@@global.read_only OR @@global.innodb_read_only)',
        };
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

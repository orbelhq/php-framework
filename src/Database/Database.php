<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use PDO;
use PDOStatement;
use SensitiveParameter;
use Throwable;

/**
 * SQL on PDO, for the queries that {@see \Orbel\Data\Table} does not have. A statement is always prepared, and its
 * values bound:
 *
 * ```php
 * $database->select('SELECT * FROM products WHERE price < ?', [5000]);
 * $database->run('UPDATE products SET price = price * 2 WHERE brand = ?', ['Orbel']);
 * ```
 */
final readonly class Database
{
    private Connection $connection;

    /**
     * @param PDO|(Closure(): PDO)|Connection $connection an open connection, or how to open one: only the second can be
     *                                                    opened again in a worker after the server closed it
     */
    public function __construct(PDO|Closure|Connection $connection)
    {
        $this->connection = match (true) {
            $connection instanceof Connection => $connection,
            $connection instanceof PDO => new PdoConnection(static fn(): PDO => $connection),
            default => new PdoConnection($connection),
        };
    }

    /**
     * The database of a `DATABASE_URL` ({@see DatabaseUrl}). The first statement connects.
     *
     * @param string $folder the folder that the file of SQLite starts from, when its path is relative
     * @param string $readUrl the address of the {@see replica()}, `DATABASE_READ_URL`, or an empty text without one
     */
    public static function open(
        #[SensitiveParameter]
        string $url,
        string $folder,
        #[SensitiveParameter]
        string $readUrl = '',
    ): self {
        $main = new DatabaseUrl($url, $folder);
        $replica = $readUrl === '' ? null : PdoConnection::readOnly($main->replica($readUrl)->connect(...));

        return new self(new PdoConnection($main->connect(...), $replica));
    }

    /**
     * The replica of `DATABASE_READ_URL`, for the reads that may miss the last changes, such as a list or a report; the
     * same database without that setting. It refuses every write, and reads inside the transaction that is open here.
     */
    public function replica(): self
    {
        return new self($this->connection->replica());
    }

    /**
     * Checks the connection before the next statement, and opens another one if the server closed it.
     *
     * @internal Orbel calls it before each request of a worker: it is not part of the public API.
     */
    public function recheck(): void
    {
        $this->connection->recheck();
    }

    /**
     * Stops a statement that runs for more than these seconds, 0 for never.
     *
     * @internal Orbel calls it for the requests, and never for a command: it is not part of the public API.
     */
    public function limit(int $seconds): void
    {
        $this->connection->limit($seconds);
    }

    /**
     * The driver of the connection: `sqlite`, `pgsql` or `mysql`.
     */
    public function driver(): string
    {
        $driver = $this->connection->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);

        return is_string($driver) ? $driver : '';
    }

    /**
     * What the driver of the connection writes in its own way.
     *
     * @throws DatabaseException when a connection given to the constructor has another driver
     *
     * @internal
     */
    public function dialect(): Dialect
    {
        $driver = $this->driver();

        return Dialect::tryFrom($driver)
            ?? throw new DatabaseException(sprintf(
                'Orbel speaks to SQLite, PostgreSQL and MySQL, not to "%s".',
                $driver,
            ));
    }

    /**
     * A table or a column as the SQL of the driver quotes it, so that `order` or `group` is a name like another. It
     * cannot be bound as a value, so it must be a plain name.
     *
     * @throws DatabaseException when it is not one
     */
    public function identifier(string $name): string
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*\z/', $name) === 1
            ? $this->dialect()->quote($name)
            : throw new DatabaseException(sprintf('"%s" is not a valid table or column name.', $name));
    }

    /**
     * The rows of a query.
     *
     * @param list<mixed>|array<string, mixed> $values
     *
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $values = []): array
    {
        /** @var list<array<string, mixed>> */
        return $this->execute($this->connection->pdo(), $sql, $values)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Runs a statement that changes rows, and tells how many it changed.
     *
     * @param list<mixed>|array<string, mixed> $values
     */
    public function run(string $sql, array $values = []): int
    {
        return $this->execute($this->connection->writable(), $sql, $values)->rowCount();
    }

    /**
     * Runs the statements of a script, such as a migration, which take no value.
     */
    public function runScript(string $sql): void
    {
        $this->connection->writable()->exec($sql);
    }

    /**
     * Drops every table of the database with its rows, that of the migrations included, for the migrations to write
     * them again: the whole file with SQLite, the schema that is open with PostgreSQL, and the whole database with
     * MySQL, whose user needs the right to create it again. What else they hold goes too, whoever made it.
     */
    public function erase(): void
    {
        $this->runScript($this->eraser());
    }

    /**
     * The id that the last `INSERT` of this connection gave to its row.
     */
    public function lastId(): int
    {
        return (int) $this->connection->pdo()->lastInsertId();
    }

    /**
     * Runs the work in a transaction: committed when it returns, rolled back when it throws. Inside a transaction
     * already open, the work joins it, and an error must reach the outer one: caught between them, it would leave the
     * first writes of the work in place.
     *
     * @template R
     *
     * @param Closure(self): R $work
     *
     * @return R
     */
    public function transaction(Closure $work): mixed
    {
        if ($this->connection->writable()->inTransaction()) {
            return $work($this);
        }

        $this->begin();

        try {
            $result = $work($this);
            $this->end('COMMIT');

            return $result;
        } catch (Throwable $error) {
            $this->end('ROLLBACK');

            throw $error;
        }
    }

    public function inTransaction(): bool
    {
        return $this->connection->inTransaction();
    }

    /**
     * SQLite takes its write lock at once: two transactions that read, then write, wait for each other instead of
     * failing.
     */
    private function begin(): void
    {
        $this->driver() === Dialect::Sqlite->value
            ? $this->runScript('BEGIN IMMEDIATE')
            : $this->connection->pdo()->beginTransaction();
    }

    /**
     * MySQL commits by itself on `CREATE`, `ALTER` and `DROP`: there is then no transaction left to end.
     */
    private function end(string $statement): void
    {
        $pdo = $this->connection->pdo();

        if (!$pdo->inTransaction()) {
            return;
        }

        match (true) {
            $this->driver() === Dialect::Sqlite->value => $pdo->exec($statement),
            $statement === 'COMMIT' => $pdo->commit(),
            default => $pdo->rollBack(),
        };
    }

    /**
     * The script that erases this database. Each name in it, that a migration gave, comes quoted: see {@see Dialect}.
     *
     * @psalm-taint-escape sql
     */
    private function eraser(): string
    {
        /** @var array{script: string} $row */
        $row = $this->select($this->dialect()->eraser())[0];

        return $row['script'];
    }

    /**
     * PDO sends `false` as an empty text, which PostgreSQL refuses in a boolean column: 1 and 0 fit them all.
     *
     * @param list<mixed>|array<string, mixed> $values
     */
    private function execute(PDO $pdo, string $sql, array $values): PDOStatement
    {
        $statement = $this->hasTwice($sql, $values) ? self::emulated($pdo, $sql) : $pdo->prepare($sql);
        $statement->execute(array_map(
            static fn(mixed $value): mixed => is_bool($value) ? (int) $value : $value,
            $values,
        ));

        return $statement;
    }

    /**
     * Whether a name is written twice in a statement for MySQL, which has no named values: PDO numbers them there, and
     * then takes each name once.
     *
     * @param array<array-key, mixed> $values
     */
    private function hasTwice(string $sql, array $values): bool
    {
        $isRepeated = static fn(int|string $name): bool
            => preg_match_all(sprintf('/:%s\b/', preg_quote(ltrim((string) $name, ':'), '/')), $sql) > 1;

        return !array_is_list($values)
            && $this->driver() === Dialect::Mysql->value
            && array_any(array_keys($values), $isRepeated);
    }

    /**
     * The statement whose values PDO writes itself, escaped.
     */
    private static function emulated(PDO $pdo, string $sql): PDOStatement
    {
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);

        try {
            return $pdo->prepare($sql);
        } finally {
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        }
    }
}

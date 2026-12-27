<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use PDO;
use PDOException;
use PDOStatement;
use SensitiveParameter;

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

    private Transactions $transactions;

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
        $this->transactions = new Transactions($this->connection);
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
     * Whether the server takes writes: one that became a replica still answers, and refuses them.
     *
     * @internal Orbel calls it for `GET /ready`: it is not part of the public API.
     */
    public function isWritable(): bool
    {
        return PdoConnection::takesWrites($this->connection->pdo());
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
        return $this->execute(
            $this->connection->pdo(),
            [$sql, $values],
            static fn(PDOStatement $statement): array => $statement->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    /**
     * Runs a statement that changes rows, and tells how many it changed.
     *
     * @param list<mixed>|array<string, mixed> $values
     */
    public function run(string $sql, array $values = []): int
    {
        return $this->execute(
            $this->connection->writable(),
            [$sql, $values],
            static function (PDOStatement $statement): int {
                $count = $statement->rowCount();
                // The rows of a `RETURNING`, which nobody reads here, would keep the transaction from ending.
                $statement->closeCursor();

                return $count;
            },
        );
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
        return $this->transactions->run(fn(): mixed => $work($this));
    }

    public function inTransaction(): bool
    {
        return $this->connection->inTransaction();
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
     * @template R
     *
     * @param array{string, list<mixed>|array<string, mixed>} $query the SQL and its values
     * @param Closure(PDOStatement): R $result what the statement gives, read before its transaction ends
     *
     * @return R
     *
     * @throws DatabaseException when a statement of the replica writes: the code is wrong, and the server is not
     */
    private function execute(PDO $pdo, array $query, Closure $result): mixed
    {
        [$sql, $values] = NamedValues::numbered($pdo, $query[0], array_map(
            static fn(mixed $value): mixed => is_bool($value) ? (int) $value : $value,
            $query[1],
        ));

        try {
            $statement = $pdo->prepare($sql);
            $work = static function () use ($statement, $values, $result): mixed {
                $statement->execute($values);

                return $result($statement);
            };

            return $this->transactions->needsOne($pdo, $statement) ? $this->transactions->run($work) : $work();
        } catch (PDOException $error) {
            throw $this->isFaultOfReader($error)
                ? new DatabaseException('A replica only reads: this statement writes, or locks rows.', previous: $error)
                : $error;
        }
    }

    private function isFaultOfReader(PDOException $error): bool
    {
        return $this->connection instanceof ReplicaConnection
            && Dialect::tryFrom($this->driver())?->isReadOnly($error) === true;
    }
}

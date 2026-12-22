<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Orbel\Config\Env;
use Orbel\Http\Page;
use Orbel\Http\Pages;
use Orbel\Http\Paginated;
use PDO;
use PDOStatement;

/**
 * A small SQL layer on PDO. Queries are written in SQL and always prepared; helpers cover the
 * common cases. Rows come back as arrays, or as objects when a class is given.
 *
 * ```php
 * $db->select('SELECT * FROM products WHERE price < ?', [5000], Product::class);
 * $db->insert('products', ['name' => 'Lamp', 'price' => 40]);
 * ```
 */
final readonly class Database
{
    public const string IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]*\z/';

    private Connection $connection;

    /**
     * @param PDO|Closure(): PDO $connection an open connection, or how to open one: only the second can be opened
     *                                       again in a worker after the server closed it
     */
    public function __construct(PDO|Closure $connection)
    {
        $this->connection = new Connection($connection instanceof PDO ? static fn(): PDO => $connection : $connection);
    }

    /**
     * The database of `DB_CONNECTION` (sqlite, mysql, pgsql or postgres), `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
     * `DB_USERNAME`, `DB_PASSWORD`, and TLS with `DB_SSL_MODE` and `DB_SSL_CA` (see {@see Dsn}). With SQLite, the file
     * is `database.sqlite` of the folder of `STORAGE_PATH` when `DB_DATABASE` names none. The first statement connects,
     * once it has created the folder of a SQLite file.
     */
    public static function fromEnv(Env $env): self
    {
        $source = Dsn::fromEnv($env);
        $user = $env->get('DB_USERNAME');
        $user = $user === '' ? null : $user;
        $password = $env->get('DB_PASSWORD');
        $password = $password === '' ? null : $password;

        return new self(static function () use ($env, $source, $user, $password): PDO {
            Dsn::createFolder($env);

            return PDO::connect($source->dsn, $user, $password, $source->options);
        });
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
     * Table and column names cannot be bound as parameters, so only plain identifiers are accepted.
     */
    public static function identifier(string $identifier): string
    {
        if (preg_match(self::IDENTIFIER, $identifier) !== 1) {
            throw new DatabaseException(sprintf('"%s" is not a valid table or column name.', $identifier));
        }

        return $identifier;
    }

    /**
     * The rows of a query; `Model::make()` or a repository turns them into models.
     *
     * @param list<mixed>|array<string, mixed> $params
     *
     * @return list<array<array-key, mixed>>
     */
    public function select(string $sql, array $params = []): array
    {
        $statement = $this->run($sql, $params);
        $rows = [];

        while (is_array($row = $statement->fetch(PDO::FETCH_ASSOC))) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $where column => value
     *
     * @return array<array-key, mixed>|null
     */
    public function first(string $table, array $where): ?array
    {
        [$condition, $params] = Sql::where($where);

        $sql = sprintf('SELECT * FROM %s%s LIMIT 1', self::identifier($table), $condition);

        return $this->select($sql, $params)[0] ?? null;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function find(string $table, int $id): ?array
    {
        return $this->first($table, ['id' => $id]);
    }

    /**
     * @param array<string, mixed> $where column => value
     *
     * @return list<array<array-key, mixed>>
     */
    public function all(string $table, array $where = [], string $orderBy = 'id'): array
    {
        [$condition, $params] = Sql::where($where);

        $sql = sprintf(
            'SELECT * FROM %s%s ORDER BY %s',
            self::identifier($table),
            $condition,
            self::identifier($orderBy),
        );

        return $this->select($sql, $params);
    }

    /**
     * Inserts a row and returns its id, 0 for a table without an `id` column (such as `migrations`).
     *
     * @param array<string, mixed> $values column => value
     */
    public function insert(string $table, array $values): int
    {
        $driver = $this->connection->driver();
        $sql = sprintf('INSERT INTO %s %s', self::identifier($table), Sql::inserted(array_keys($values), $driver));

        return $driver === 'pgsql' ? $this->insertReturning($sql, $values) : $this->insertWithLastId($sql, $values);
    }

    /**
     * The id of a row, 0 when it has none that is a number.
     *
     * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
     *
     * @param array<array-key, mixed> $row
     */
    public static function idOf(array $row): int
    {
        $id = $row['id'] ?? null;

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insertWithLastId(string $sql, array $values): int
    {
        $this->run($sql, array_values($values));

        return (int) $this->connection->pdo()->lastInsertId();
    }

    /**
     * PostgreSQL: lastval() fails, and aborts the transaction, on a table without a sequence (`migrations`).
     *
     * @param array<string, mixed> $values
     */
    private function insertReturning(string $sql, array $values): int
    {
        $row = $this->run($sql . ' RETURNING *', array_values($values))->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::idOf($row) : 0;
    }

    /**
     * Changes the given columns of a row and returns the number of rows changed.
     *
     * @param array<string, mixed> $values column => value
     */
    public function update(string $table, int $id, array $values): int
    {
        $set = implode(', ', Sql::equals(array_keys($values)));
        $sql = sprintf('UPDATE %s SET %s WHERE id = ?', self::identifier($table), $set);

        return $this->run($sql, [...array_values($values), $id])->rowCount();
    }

    public function delete(string $table, int $id): bool
    {
        return $this->run(sprintf('DELETE FROM %s WHERE id = ?', self::identifier($table)), [$id])->rowCount() > 0;
    }

    /**
     * Runs a query for one page and counts all its rows.
     *
     * @param list<mixed>|array<string, mixed> $params
     *
     * @return Paginated<array<array-key, mixed>>
     */
    public function paginate(string $sql, array $params, Page $page): Paginated
    {
        $total = (int) $this->run(sprintf('SELECT COUNT(*) FROM (%s) AS counted', $sql), $params)->fetchColumn();
        $pageSql = sprintf('%s LIMIT %d OFFSET %d', $sql, $page->size, $page->offset());

        return new Paginated($this->select($pageSql, $params), new Pages($page, $total));
    }

    /**
     * Runs the callback in a transaction: committed when it returns, rolled back when it throws. Inside a
     * transaction already open, the callback joins it: the outer one commits or rolls back, so an error of the
     * callback must reach it. Caught inside, it leaves the earlier writes of the callback in place (and, on
     * PostgreSQL, the transaction aborted).
     *
     * @template R
     *
     * @param Closure(self): R $callback
     *
     * @return R
     */
    public function transaction(Closure $callback): mixed
    {
        return $this->connection->transaction(fn(): mixed => $callback($this));
    }

    /**
     * Runs the callback, which writes what it reads, in a transaction or in the one already open: on SQLite, a new
     * one takes the write lock of the database at its start (see Connection::writing()).
     *
     * @internal Orbel runs it for you: it is not part of the public API.
     *
     * @template R
     *
     * @param Closure(self): R $callback
     *
     * @return R
     */
    public function writing(Closure $callback): mixed
    {
        return $this->connection->writing(fn(): mixed => $callback($this));
    }

    /**
     * The row, which no other transaction changes before this one ends: another change of it waits. `SELECT ... FOR
     * UPDATE` on MySQL, `FOR NO KEY UPDATE` on PostgreSQL; on SQLite, the transaction of writing() holds the write
     * lock of the whole database.
     *
     * @internal Orbel runs it for you, inside writing(): it is not part of the public API.
     *
     * @return array<array-key, mixed>|null
     */
    public function findForUpdate(string $table, int $id): ?array
    {
        $lock = Sql::forUpdate($this->connection->driver());
        $sql = sprintf('SELECT * FROM %s WHERE id = ?%s', self::identifier($table), $lock);

        return $this->select($sql, [$id])[0] ?? null;
    }

    /**
     * Runs a statement that returns no rows, such as a migration.
     */
    public function execute(string $sql): void
    {
        $this->connection->pdo()->exec($sql);
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     */
    private function run(string $sql, array $params): PDOStatement
    {
        $statement = $this->connection->pdo()->prepare($sql);
        // PDO sends false as an empty string, which PostgreSQL refuses in a boolean column: send 1 and 0.
        $statement->execute(array_map(
            static fn(mixed $value): mixed => is_bool($value) ? (int) $value : $value,
            $params,
        ));

        return $statement;
    }
}

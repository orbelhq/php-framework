<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Orbel\Config\Env;
use Orbel\Data\Hydrator;
use Orbel\Http\Page;
use Orbel\Http\Pages;
use Orbel\Http\Paginated;
use PDO;
use PDOStatement;
use Throwable;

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

    public function __construct(private PDO $pdo)
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Connects with `DB_CONNECTION` (sqlite, mysql, pgsql or postgres), `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
     * `DB_USERNAME`, `DB_PASSWORD`, and TLS with `DB_SSL_MODE` and `DB_SSL_CA` (see {@see Dsn}).
     */
    public static function fromEnv(Env $env): self
    {
        $source = Dsn::fromEnv($env);
        $user = $env->get('DB_USERNAME');
        $password = $env->get('DB_PASSWORD');
        $password = $password === '' ? null : $password;

        return new self(PDO::connect($source->dsn, $user === '' ? null : $user, $password, $source->options));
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
     * @template T of object
     *
     * @param list<mixed>|array<string, mixed> $params
     * @param class-string<T>|null $class
     *
     * @return ($class is null ? list<array<array-key, mixed>> : list<T>)
     */
    public function select(string $sql, array $params = [], ?string $class = null): array
    {
        $statement = $this->run($sql, $params);
        $rows = [];

        while (is_array($row = $statement->fetch(PDO::FETCH_ASSOC))) {
            $rows[] = $row;
        }

        if ($class === null) {
            return $rows;
        }

        return array_map(new Hydrator($class)->hydrate(...), $rows);
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $where column => value
     * @param class-string<T>|null $class
     *
     * @return ($class is null ? array<array-key, mixed>|null : T|null)
     */
    public function first(string $table, array $where, ?string $class = null): array|object|null
    {
        [$condition, $params] = Sql::where($where);

        $sql = sprintf('SELECT * FROM %s%s LIMIT 1', self::identifier($table), $condition);

        return $this->select($sql, $params, $class)[0] ?? null;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>|null $class
     *
     * @return ($class is null ? array<array-key, mixed>|null : T|null)
     */
    public function find(string $table, int $id, ?string $class = null): array|object|null
    {
        return $this->first($table, ['id' => $id], $class);
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $where column => value
     * @param class-string<T>|null $class
     *
     * @return ($class is null ? list<array<array-key, mixed>> : list<T>)
     */
    public function all(string $table, array $where = [], string $orderBy = 'id', ?string $class = null): array
    {
        [$condition, $params] = Sql::where($where);

        $sql = sprintf(
            'SELECT * FROM %s%s ORDER BY %s',
            self::identifier($table),
            $condition,
            self::identifier($orderBy),
        );

        return $this->select($sql, $params, $class);
    }

    /**
     * Inserts a row and returns its id, 0 for a table without an `id` column (such as `migrations`).
     *
     * @param array<string, mixed> $values column => value
     */
    public function insert(string $table, array $values): int
    {
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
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

        return (int) $this->pdo->lastInsertId();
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
     * @template T of object
     *
     * @param list<mixed>|array<string, mixed> $params
     * @param class-string<T>|null $class
     *
     * @return ($class is null ? Paginated<array<array-key, mixed>> : Paginated<T>)
     */
    public function paginate(string $sql, array $params, Page $page, ?string $class = null): Paginated
    {
        $total = (int) $this->run(sprintf('SELECT COUNT(*) FROM (%s) AS counted', $sql), $params)->fetchColumn();
        $pageSql = sprintf('%s LIMIT %d OFFSET %d', $sql, $page->size, $page->offset());

        return $class === null
            ? new Paginated($this->select($pageSql, $params), new Pages($page, $total))
            : new Paginated($this->select($pageSql, $params, $class), new Pages($page, $total));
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
        return $this->pdo->inTransaction() ? $callback($this) : $this->inNewTransaction($callback);
    }

    /**
     * @template R
     *
     * @param Closure(self): R $callback
     *
     * @return R
     */
    private function inNewTransaction(Closure $callback): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $callback($this);
            $this->end(commit: true);

            return $result;
        } catch (Throwable $error) {
            $this->end(commit: false);

            throw $error;
        }
    }

    /**
     * Commits or rolls back the open transaction. MySQL commits by itself on CREATE, ALTER and DROP: there is then
     * no transaction left to end.
     */
    private function end(bool $commit): void
    {
        if ($this->pdo->inTransaction()) {
            $commit ? $this->pdo->commit() : $this->pdo->rollBack();
        }
    }

    /**
     * Runs a statement that returns no rows, such as a migration.
     */
    public function execute(string $sql): void
    {
        $this->pdo->exec($sql);
    }

    /**
     * @param list<mixed>|array<string, mixed> $params
     */
    private function run(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        // PDO sends false as an empty string, which PostgreSQL refuses in a boolean column: send 1 and 0.
        $statement->execute(array_map(
            static fn(mixed $value): mixed => is_bool($value) ? (int) $value : $value,
            $params,
        ));

        return $statement;
    }
}

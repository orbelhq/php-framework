<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Orbel\Config\Env;
use Orbel\Data\Hydrator;
use Orbel\Http\Page;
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
        [$condition, $params] = self::where($where);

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
        [$condition, $params] = self::where($where);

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
        $sql = sprintf('INSERT INTO %s %s', self::identifier($table), self::inserted(array_keys($values), $driver));

        if ($driver !== 'pgsql') {
            $this->run($sql, array_values($values));

            return (int) $this->pdo->lastInsertId();
        }

        // PostgreSQL: lastval() fails, and aborts the transaction, on a table without a sequence (`migrations`).
        $row = $this->run($sql . ' RETURNING *', array_values($values))->fetch(PDO::FETCH_ASSOC);

        return is_array($row) && is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0;
    }

    /**
     * The columns and values of an `INSERT`: a row of only default values has no column, which MySQL writes
     * `() VALUES ()` and the others `DEFAULT VALUES`.
     *
     * @param list<string> $columns
     */
    private static function inserted(array $columns, mixed $driver): string
    {
        if ($columns === []) {
            return $driver === 'mysql' ? '() VALUES ()' : 'DEFAULT VALUES';
        }

        $placeholders = implode(', ', array_fill_keys($columns, '?'));

        return sprintf('(%s) VALUES (%s)', implode(', ', array_map(self::identifier(...), $columns)), $placeholders);
    }

    /**
     * Changes the given columns of a row and returns the number of rows changed.
     *
     * @param array<string, mixed> $values column => value
     */
    public function update(string $table, int $id, array $values): int
    {
        $set = implode(', ', self::equals(array_keys($values)));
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
            ? new Paginated($this->select($pageSql, $params), $total, $page)
            : new Paginated($this->select($pageSql, $params, $class), $total, $page);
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
        if ($this->pdo->inTransaction()) {
            return $callback($this);
        }

        $this->pdo->beginTransaction();

        try {
            $result = $callback($this);

            // MySQL commits by itself on CREATE, ALTER and DROP: there is then no transaction left to commit.
            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $error;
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

    /**
     * @param array<string, mixed> $where
     *
     * @return array{string, list<mixed>}
     */
    private static function where(array $where): array
    {
        if ($where === []) {
            return ['', []];
        }

        return [' WHERE ' . implode(' AND ', self::equals(array_keys($where))), array_values($where)];
    }

    /**
     * `column = ?` for each column, to assign or to compare a bound value.
     *
     * @param list<string> $columns
     *
     * @return list<string>
     */
    private static function equals(array $columns): array
    {
        return array_map(static fn(string $column): string => self::identifier($column) . ' = ?', $columns);
    }
}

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
    public const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]*\z/';

    public function __construct(private PDO $pdo)
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    /**
     * Connects with `DB_CONNECTION` (sqlite, mysql, pgsql or postgres), `DB_HOST`, `DB_PORT`,
     * `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`.
     */
    public static function fromEnv(Env $env): self
    {
        $driver = $env->get('DB_CONNECTION', 'sqlite');
        $database = $env->get('DB_DATABASE');
        $host = $env->get('DB_HOST', '127.0.0.1');

        $dsn = match ($driver) {
            'sqlite' => 'sqlite:' . $database,
            'mysql' => sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $host,
                $env->int('DB_PORT', 3306),
                $database,
            ),
            'pgsql', 'postgres' => sprintf(
                'pgsql:host=%s;port=%d;dbname=%s',
                $host,
                $env->int('DB_PORT', 5432),
                $database,
            ),
            default => throw new DatabaseException(
                sprintf('Unknown DB_CONNECTION "%s": use sqlite, mysql or pgsql.', $driver),
            ),
        };

        $user = $env->get('DB_USERNAME');
        $password = $env->get('DB_PASSWORD');

        return new self(new PDO($dsn, $user === '' ? null : $user, $password === '' ? null : $password));
    }

    /**
     * @template T of object
     *
     * @param list<mixed>|array<string, mixed> $params
     * @param class-string<T>|null $class
     *
     * @return ($class is null ? list<array<string, mixed>> : list<T>)
     */
    public function select(string $sql, array $params = [], ?string $class = null): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->run($sql, $params)->fetchAll();

        if ($class === null) {
            return $rows;
        }

        return array_map(static fn(array $row): object => Hydrator::hydrate($class, $row), $rows);
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $where column => value
     * @param class-string<T>|null $class
     *
     * @return ($class is null ? array<string, mixed>|null : T|null)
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
     * @return ($class is null ? array<string, mixed>|null : T|null)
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
     * @return ($class is null ? list<array<string, mixed>> : list<T>)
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
     * Inserts a row and returns its id.
     *
     * @param array<string, mixed> $values column => value
     */
    public function insert(string $table, array $values): int
    {
        $columns = array_map(self::identifier(...), array_keys($values));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $table = self::identifier($table);
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $columns), $placeholders);
        $this->run($sql, array_values($values));

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Changes the given columns of a row and returns the number of rows changed.
     *
     * @param array<string, mixed> $values column => value
     */
    public function update(string $table, int $id, array $values): int
    {
        $assign = static fn(string $column): string => self::identifier($column) . ' = ?';
        $set = implode(', ', array_map($assign, array_keys($values)));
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
     * @return ($class is null ? Paginated<array<string, mixed>> : Paginated<T>)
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
     * Runs the callback in a transaction: committed when it returns, rolled back when it throws.
     *
     * @template R
     *
     * @param Closure(self): R $callback
     *
     * @return R
     */
    public function transaction(Closure $callback): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $callback($this);
            $this->pdo->commit();

            return $result;
        } catch (Throwable $error) {
            $this->pdo->rollBack();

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
        $statement->execute($params);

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

        $condition = static fn(string $name): string => self::identifier($name) . ' = ?';
        $conditions = array_map($condition, array_keys($where));

        return [' WHERE ' . implode(' AND ', $conditions), array_values($where)];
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
}

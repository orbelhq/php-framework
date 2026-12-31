<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use Orbel\Persistence\Statement\Statement;
use Override;
use PDO;
use PDOException;
use PDOStatement;

/** @internal */
final readonly class PdoConnection implements OpenConnection
{
    private function __construct(private PDO $pdo) {}

    /** @param Closure(): PDO $open */
    public static function open(Closure $open): self
    {
        return new self(self::withSqlErrors($open));
    }

    #[Override]
    public function run(string $sql): void
    {
        self::withSqlErrors(fn(): int|false => $this->pdo->exec($sql));
    }

    #[Override]
    public function query(Statement $statement): Result
    {
        return self::withSqlErrors(function () use ($statement): Result {
            $prepared = $this->pdo->prepare($statement->sql);
            self::bind($prepared, $statement->values);
            $prepared->execute();
            $rows = $prepared->columnCount() === 0 ? [] : $prepared->fetchAll(PDO::FETCH_ASSOC);
            $lines = array_map(static fn(mixed $row): array => (array) $row, array_values($rows));

            return new Result($lines, $prepared->rowCount());
        });
    }

    /** PDO never waits for an answer when it closes. */
    #[Override]
    public function stopWaiting(): void {}

    /** @param list<bool|int|string|null> $values */
    private static function bind(PDOStatement $prepared, array $values): void
    {
        foreach ($values as $position => $value) {
            $prepared->bindValue($position + 1, $value, match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            });
        }
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private static function withSqlErrors(Closure $work): mixed
    {
        try {
            return $work();
        } catch (PDOException $error) {
            throw SqlError::of($error);
        }
    }
}

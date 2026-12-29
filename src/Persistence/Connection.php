<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Closure;
use LogicException;
use Orbel\Persistence\Engine\Engine;
use Override;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/** @internal */
final class Connection implements Source
{
    /** A connection that the database closed while it waited says so at once. */
    private const int AT_ONCE = 1_000_000_000;

    /** A change of a large table takes hours. */
    private const int MIGRATION_SECONDS = 86_400;

    public private(set) Engine $engine;

    private ?PDO $pdo = null;

    public function __construct(private readonly Engine $usual)
    {
        $this->engine = $usual;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function withStatementLimit(int $seconds, Closure $work): mixed
    {
        if ($seconds === Engine::STATEMENT_SECONDS) {
            return $work();
        }

        $engine = $this->usual->withStatementLimit($seconds);

        if ($engine === $this->usual) {
            return $work();
        }

        // MySQL takes its limit when it opens.
        [$this->engine, $this->pdo] = [$engine, null];

        try {
            return $work();
        } finally {
            [$this->engine, $this->pdo] = [$this->usual, null];
        }
    }

    #[Override]
    public function rows(Statement $statement): array
    {
        $rows = [];

        foreach ($this->prepared($statement)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = new Row((array) $row);
        }

        return $rows;
    }

    /** @return list<Row> what a read finds outside of a transaction */
    public function read(Statement $statement): array
    {
        $rows = fn(): array => $this->rows($statement);
        $read = fn(PDO $pdo): array => $this->engine->read($pdo, $rows);

        return $this->withReconnection(fn(): array => $this->withDatabaseErrors($statement->sql, $read));
    }

    /** @return int how many lines it found */
    public function execute(Statement $statement): int
    {
        return $this->prepared($statement)->rowCount();
    }

    /**
     * The database can close a connection that waits: a new one does the work again. Never inside a transaction,
     * because what it had begun is lost, and never after a long silence, because it would last twice as long.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function withReconnection(Closure $work): mixed
    {
        $wasOpen = $this->pdo !== null;
        $start = hrtime(true);

        try {
            return $work();
        } catch (DatabaseError $error) {
            $wasClosed = $wasOpen && $error->failure === Failure::ConnectionLost;

            return $wasClosed && hrtime(true) - $start < self::AT_ONCE ? $work() : throw $error;
        }
    }

    public function begin(Isolation $isolation): void
    {
        $this->withReconnection(fn() => array_map($this->script(...), $this->engine->begin($isolation)));
    }

    public function script(string $sql): void
    {
        $this->timed($sql, static fn(PDO $pdo): int|false => $pdo->exec($sql));
    }

    public function refuseUnsafeServer(): void
    {
        $danger = $this->withDatabaseErrors('SELECT version()', $this->engine->unsafeReason(...));

        if ($danger !== '') {
            throw new LogicException("This database cannot be used: {$danger}.");
        }
    }

    public function canDropTables(): bool
    {
        return $this->withDatabaseErrors('the rights of the account', $this->engine->canDropTables(...));
    }

    /** @param Closure(): void $work */
    public function migrate(Closure $work): void
    {
        $this->withStatementLimit(self::MIGRATION_SECONDS, fn() => $this->migrateNow($work));
    }

    /** @param Closure(): void $work */
    private function migrateNow(Closure $work): void
    {
        try {
            $this->withDatabaseErrors('the migrations', fn(PDO $pdo) => $this->engine->migrate($pdo, $work));
        } catch (Throwable $failure) {
            $this->rollBack();

            throw $failure;
        }
    }

    /** @param Closure(): void $work */
    public function together(Closure $work): void
    {
        $this->withDatabaseErrors('the migrations', fn(PDO $pdo) => $this->engine->together($pdo, $work));
    }

    /** A connection that cannot undo is closed: the database then undoes what it had begun. */
    public function rollBack(): void
    {
        try {
            $this->pdo?->exec('ROLLBACK');
        } catch (PDOException) {
            $this->pdo = null;
        }
    }

    private function prepared(Statement $statement): PDOStatement
    {
        return $this->timed($statement->sql, static function (PDO $pdo) use ($statement): PDOStatement {
            $prepared = $pdo->prepare($statement->sql);
            self::bind($prepared, $statement->values);
            $prepared->execute();

            return $prepared;
        });
    }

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
     * @param Closure(PDO): T $work
     * @return T
     */
    private function timed(string $sql, Closure $work): mixed
    {
        $start = hrtime(true);

        try {
            return $this->withDatabaseErrors($sql, $work);
        } finally {
            SlowStatement::notice($sql, $start);
        }
    }

    /**
     * @template T
     * @param Closure(PDO): T $work
     * @return T
     */
    private function withDatabaseErrors(string $sql, Closure $work): mixed
    {
        try {
            $this->pdo ??= $this->engine->open();

            return $work($this->pdo);
        } catch (PDOException $error) {
            throw $this->explain($error, $sql);
        }
    }

    private function explain(PDOException $error, string $sql): DatabaseError
    {
        $failure = $this->pdo === null ? Failure::ConnectionLost : $this->engine->failure($error);
        $key = $failure === Failure::Duplicate && $this->pdo !== null ? $this->engine->key($this->pdo, $error) : '';

        if ($failure === Failure::ConnectionLost) {
            $this->pdo = null;
        }

        return new DatabaseError($failure, $error, $sql, $key);
    }
}

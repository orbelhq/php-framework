<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Override;
use PDO;
use Pdo\Sqlite;
use PDOStatement;

/**
 * SQLite, whose file takes one write at a time: each transaction waits for its turn, and so does a statement alone that
 * writes, which runs in one of its own.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class SqliteDriver implements Driver
{
    /**
     * The statements that write and that SQLite refuses in a transaction, or that open one: they wait for its lock as
     * SQLite does. The spaces and the comments before them are part of the pattern.
     */
    private const string ALONE = '~^(?:\s|--[^\n]*+|/\*.*?\*/)*+(?:BEGIN|PRAGMA|VACUUM)\b~is';

    private readonly PdoDriver $driver;

    /** The turns of the file, null for a database in memory, and false until the first write. */
    private Turns|false|null $turns = false;

    /**
     * @param bool $isReader whether it refuses the statements that write
     */
    public function __construct(private readonly PDO $pdo, private readonly bool $isReader = false)
    {
        $this->driver = new PdoDriver($pdo);
    }

    /**
     * The same connection, for the reads alone: SQLite has no server that refuses the others.
     */
    public function reader(): self
    {
        return new self($this->pdo, isReader: true);
    }

    #[Override]
    public function name(): string
    {
        return $this->driver->name();
    }

    #[Override]
    public function select(string $sql, array $values): array
    {
        /** @var list<array<string, mixed>> */
        return $this->execute(
            $sql,
            $values,
            static fn(PDOStatement $statement): array => $statement->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    #[Override]
    public function run(string $sql, array $values): int
    {
        return $this->execute($sql, $values, static fn(PDOStatement $statement): int => $statement->rowCount());
    }

    #[Override]
    public function runScript(string $sql): void
    {
        $this->driver->runScript($sql);
    }

    #[Override]
    public function number(string $sql): int
    {
        return $this->driver->number($sql);
    }

    #[Override]
    public function lastId(): int
    {
        return $this->driver->lastId();
    }

    /**
     * SQLite takes its write lock at once: two transactions that read, then write, wait for each other instead of
     * failing.
     */
    #[Override]
    public function begin(): void
    {
        $turns = $this->turns();
        $turns === null ? $this->runScript('BEGIN IMMEDIATE') : $turns->begin($this->pdo);
    }

    /**
     * The work may have ended the transaction itself, with a script.
     */
    #[Override]
    public function commit(): void
    {
        if ($this->inTransaction()) {
            $this->runScript('COMMIT');
            $this->turns()?->next();
        }
    }

    #[Override]
    public function rollBack(): void
    {
        $this->runScript('ROLLBACK');
        $this->turns()?->next();
    }

    #[Override]
    public function inTransaction(): bool
    {
        return $this->driver->inTransaction();
    }

    #[Override]
    public function limit(int $seconds, int $wait): void
    {
        $this->driver->limit($seconds, $wait);
    }

    /**
     * @template R
     *
     * @param array<array-key, mixed> $values
     * @param Closure(PDOStatement): R $result what the statement gives, read before its transaction ends
     *
     * @return R
     */
    private function execute(string $sql, array $values, Closure $result): mixed
    {
        $statement = $this->pdo->prepare($sql);
        self::bind($statement, $values);
        $work = static function () use ($statement, $result): mixed {
            $statement->execute();
            $read = $result($statement);
            // The rows that a `RETURNING` gives and that nobody read would keep the transaction from ending.
            $statement->closeCursor();

            return $read;
        };

        return $this->takesTurn($statement) ? Transaction::run($this, $work) : $work();
    }

    /**
     * PDO sends a value as a text unless told otherwise. SQLite puts a text after any number, so that `COUNT(*) > ?`
     * would never be true, and only turns it into a number beside a column of that type.
     *
     * @param array<array-key, mixed> $values
     */
    private static function bind(PDOStatement $statement, array $values): void
    {
        foreach ($values as $key => $value) {
            $place = is_int($key) ? $key + 1 : $key;
            $statement->bindValue($place, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }

    /**
     * Whether the statement runs in a transaction of its own, to write in its turn.
     *
     * @throws DatabaseException when it writes on the connection of the reads
     */
    private function takesTurn(PDOStatement $statement): bool
    {
        if (!self::writes($statement)) {
            return false;
        }

        return $this->isReader
            ? throw new DatabaseException('A replica only reads: this statement writes.')
            : !$this->inTransaction() && $this->turns() !== null;
    }

    /**
     * SQLite itself says it: an `INSERT` can come after a `WITH`, and give rows back.
     */
    private static function writes(PDOStatement $statement): bool
    {
        return $statement->getAttribute(Sqlite::ATTR_READONLY_STATEMENT) === false
            && preg_match(self::ALONE, $statement->queryString) !== 1;
    }

    private function turns(): ?Turns
    {
        if ($this->turns === false) {
            $this->turns = Turns::of($this->pdo);
        }

        return $this->turns;
    }
}

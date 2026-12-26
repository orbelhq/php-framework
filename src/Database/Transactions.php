<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use PDO;
use Pdo\Sqlite;
use PDOStatement;
use Throwable;
use WeakMap;

/**
 * The transactions of a connection. A file of SQLite takes one write at a time: there, each transaction waits for its
 * turn, and so does a statement alone that writes, which runs in one of its own.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Transactions
{
    /**
     * The statements that write and that SQLite refuses in a transaction, or that open one: they wait for its lock as
     * SQLite does. The spaces and the comments before them are part of the pattern.
     */
    private const string ALONE = '~^(?:\s|--[^\n]*+|/\*.*?\*/)*+(?:BEGIN|PRAGMA|VACUUM)\b~is';

    /** @var WeakMap<PDO, Turns|null> the turns of each open connection; null for a database that has none */
    private WeakMap $turns;

    public function __construct(private Connection $connection)
    {
        $this->turns = new WeakMap();
    }

    /**
     * Runs the work in a transaction, or in the one that is already open.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     */
    public function run(Closure $work): mixed
    {
        if ($this->connection->writable()->inTransaction()) {
            return $work();
        }

        $this->begin();

        try {
            $result = $work();
            $this->end('COMMIT');

            return $result;
        } catch (Throwable $error) {
            $this->end('ROLLBACK');

            throw $error;
        }
    }

    /**
     * Whether the statement runs in a transaction of its own, to write in its turn. SQLite itself says that it writes:
     * an `INSERT` can come after a `WITH`, and give rows back.
     */
    public function needsOne(PDO $pdo, PDOStatement $statement): bool
    {
        return self::isSqlite($pdo)
            && !$pdo->inTransaction()
            && $statement->getAttribute(Sqlite::ATTR_READONLY_STATEMENT) === false
            && $this->turns($pdo) !== null
            && preg_match(self::ALONE, $statement->queryString) !== 1;
    }

    /**
     * SQLite takes its write lock at once: two transactions that read, then write, wait for each other instead of
     * failing.
     */
    private function begin(): void
    {
        $pdo = $this->connection->writable();
        $turns = $this->turns($pdo);

        match (true) {
            $turns !== null => $turns->begin($pdo),
            self::isSqlite($pdo) => $pdo->exec('BEGIN IMMEDIATE'),
            default => $pdo->beginTransaction(),
        };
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
            self::isSqlite($pdo) => $pdo->exec($statement),
            $statement === 'COMMIT' => $pdo->commit(),
            default => $pdo->rollBack(),
        };
        $this->turns($pdo)?->next();
    }

    private function turns(PDO $pdo): ?Turns
    {
        if (!$this->turns->offsetExists($pdo)) {
            $this->turns[$pdo] = self::isSqlite($pdo) ? Turns::of($pdo) : null;
        }

        return $this->turns[$pdo];
    }

    private static function isSqlite(PDO $pdo): bool
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === Dialect::Sqlite->value;
    }
}

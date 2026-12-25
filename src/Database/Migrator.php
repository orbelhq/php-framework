<?php

declare(strict_types=1);

namespace Orbel\Database;

use Orbel\Filesystem\Files;
use PDOException;

/**
 * Applies the SQL files of `database/migrations/` by name (`0001_create_products.sql`), each in a transaction, and
 * records them in the table `migrations`. A process that starts while another one migrates waits for it. MySQL commits
 * by itself on `CREATE`, `ALTER` and `DROP`: there, a file that fails can leave its first statements applied.
 *
 * A statement that waits more than 5 seconds for a table fails its file, instead of making the API wait behind it: run
 * the migrations again. A file whose first line is `-- orbel:no-transaction` runs outside a transaction and holds one
 * statement, such as the `CREATE INDEX CONCURRENTLY` of PostgreSQL, which waits for as long as it needs: nobody waits
 * behind it. On SQLite, whose transaction is the lock, that line changes nothing.
 */
final readonly class Migrator
{
    /** The first line of a file that runs outside a transaction. */
    private const string ALONE = '/\A-- orbel:no-transaction\r?$/m';

    /**
     * The statements of PostgreSQL that wait while the others use the table, and that a timeout would leave half done,
     * with a comment or not between two words. A name, a text or a comment that holds the word changes nothing.
     */
    private const string CONCURRENT = <<<'REGEX'
        ~(?(DEFINE)
            (?<comment>/\*(?:[^*/]++|\*(?!/)|/(?!\*)|(?&comment))*+\*/)
            (?<blank>(?:\s++|--[^\n]*+|(?&comment))++)
            (?<name>(?:"[^"]*+"|[\w.$\x80-\xff]++)++)
            (?<on>concurrently(?:(?&blank)(?:true|on|1))?+(?&blank)?+[,)])
            (?<options>\((?:(?!(?&on))[\w\s,]|(?&comment)|--[^\n]*+)*+(?&on)[^)]*+)
        )
        \A(?&blank)?+(?:
            create(?&blank)(?:unique(?&blank))?+index(?&blank)concurrently\b
            |drop(?&blank)index(?&blank)concurrently\b
            |reindex(?&blank)(?:\([^)]*+\)(?&blank)?+)?+(?:index|table|schema|database|system)(?&blank)concurrently\b
            |reindex(?&blank)?+(?&options)
            |alter(?&blank)table(?&blank)(?:if(?&blank)exists(?&blank))?+(?&name)(?&blank)
                detach(?&blank)partition(?&blank)(?&name)(?&blank)concurrently\b
        )~xi
        REGEX;

    private const string UNDO = ' It ran outside a transaction: undo what it left before you run it again.';

    private MigrationLock $lock;

    public function __construct(private Database $database, private string $folder)
    {
        $this->lock = new MigrationLock($database);
    }

    /**
     * @return list<string> the files that this run applied
     *
     * @throws DatabaseException when a file fails, with its name and the error of the database; those before it stay
     */
    public function migrate(): array
    {
        return $this->lock->hold(function (): array {
            $pending = array_diff_key($this->files(), $this->applied());

            return array_keys(array_filter($pending, $this->apply(...), ARRAY_FILTER_USE_BOTH));
        });
    }

    /**
     * @return array<string, string|null> when each file was applied (UTC), by its name; null while it waits
     */
    public function status(): array
    {
        $applied = $this->applied();

        return array_map(static fn(string $file): ?string => $applied[basename($file)] ?? null, $this->files());
    }

    /**
     * Runs the file and records it, unless another process did in the meantime.
     *
     * @return bool whether this run applied it
     */
    private function apply(string $file, string $name): bool
    {
        $sql = Files::contents($file);
        $isAlone = $this->isAlone($sql);

        try {
            return $isAlone
                ? $this->runAlone($sql, $name)
                : $this->database->transaction(fn(): bool => $this->isPending($name) && $this->run($sql, $name));
        } catch (PDOException $error) {
            $message = sprintf('Migration "%s" failed: %s', $name, $error->getMessage());

            throw new DatabaseException($message . ($isAlone ? self::UNDO : ''), previous: $error);
        }
    }

    private function isPending(string $name): bool
    {
        return !array_key_exists($name, $this->applied());
    }

    private function isAlone(string $sql): bool
    {
        return preg_match(self::ALONE, $sql) === 1 && $this->database->dialect() !== Dialect::Sqlite;
    }

    private function isConcurrent(string $sql): bool
    {
        return preg_match(self::CONCURRENT, $sql) === 1 && $this->database->dialect() === Dialect::Postgres;
    }

    private function runAlone(string $sql, string $name): bool
    {
        $run = fn(): bool => $this->run($sql, $name);

        return $this->isPending($name) && ($this->isConcurrent($sql) ? $this->lock->patiently($run) : $run());
    }

    private function run(string $sql, string $name): bool
    {
        $this->database->runScript($sql);

        return $this->record($name);
    }

    private function record(string $name): bool
    {
        $values = [$name, gmdate('Y-m-d H:i:s')];

        return $this->database->run('INSERT INTO migrations (name, applied_at) VALUES (?, ?)', $values) === 1;
    }

    /**
     * @return array<string, string> when each file was applied, by its name
     */
    private function applied(): array
    {
        $this->database->runScript(
            'CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(255) PRIMARY KEY, applied_at VARCHAR(32) NOT NULL)',
        );

        /** @var array<string, string> */
        return array_column($this->database->select('SELECT name, applied_at FROM migrations'), 'applied_at', 'name');
    }

    /**
     * @return array<string, string> the path of each file, by its name
     */
    private function files(): array
    {
        $files = Files::matching($this->folder . '/*.sql');
        sort($files);

        return array_combine(array_map(basename(...), $files), $files);
    }
}

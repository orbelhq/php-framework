<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Orbel\Filesystem\Files;
use PDOException;

/**
 * Applies the SQL files of `database/migrations/` by name (`0001_create_products.sql`), each in a transaction, and
 * records them in the table `migrations`. A process that starts while another one migrates waits for it. MySQL commits
 * by itself on `CREATE`, `ALTER` and `DROP`: there, a file that fails can leave its first statements applied.
 */
final readonly class Migrator
{
    /** The name of the lock of MySQL, and its number for PostgreSQL. */
    private const string LOCK = 'orbel.migrations';

    /** How long a process waits for the migrations of another one, in seconds. */
    private const int WAIT = 60;

    public function __construct(private Database $database, private string $folder) {}

    /**
     * @return list<string> the files that this run applied
     *
     * @throws DatabaseException when a file fails, with its name and the error of the database; those before it stay
     */
    public function migrate(): array
    {
        return $this->locked(function (): array {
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
     * Runs the work while no other process migrates. SQLite needs no lock of its own: `apply()` holds its write lock.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     */
    private function locked(Closure $work): mixed
    {
        [$take, $release] = self::lock($this->database->dialect());

        if (!in_array($this->database->select($take)[0]['held'] ?? 0, [1, '1'], true)) {
            throw new DatabaseException('Another process has been applying the migrations for too long.');
        }

        try {
            return $work();
        } finally {
            $this->database->select($release);
        }
    }

    /**
     * @return array{string, string} how to take the lock of the migrations, and how to give it back
     */
    private static function lock(Dialect $dialect): array
    {
        $key = crc32(self::LOCK);

        return match ($dialect) {
            Dialect::Sqlite => ['SELECT 1 AS held', 'SELECT 1'],
            Dialect::Postgres => [sprintf('SELECT 1 AS held FROM pg_advisory_lock(%d)', $key),
                sprintf('SELECT pg_advisory_unlock(%d)', $key)],
            Dialect::Mysql => [sprintf("SELECT GET_LOCK('%s', %d) AS held", self::LOCK, self::WAIT),
                sprintf("SELECT RELEASE_LOCK('%s')", self::LOCK)],
        };
    }

    /**
     * Runs the file and records it, unless another process did in the meantime.
     *
     * @return bool whether this run applied it
     */
    private function apply(string $file, string $name): bool
    {
        try {
            return $this->database->transaction(
                fn(): bool => !array_key_exists($name, $this->applied()) && $this->run($file, $name),
            );
        } catch (PDOException $error) {
            $message = sprintf('Migration "%s" failed: %s', $name, $error->getMessage());

            throw new DatabaseException($message, previous: $error);
        }
    }

    private function run(string $file, string $name): bool
    {
        $this->database->runScript(Files::contents($file));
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

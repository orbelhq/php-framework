<?php

declare(strict_types=1);

namespace Orbel\Database;

use Orbel\Filesystem\Files;
use PDOException;

/**
 * Applies the SQL files of `database/migrations/` in name order (`0001_create_products.sql`),
 * each in a transaction, and records the applied ones in the `migrations` table. MySQL commits by itself on `CREATE`,
 * `ALTER` and `DROP`: there, a file that fails can leave its first statements applied. A file that fails is named in
 * the error, and the files before it in the run stay applied.
 */
final readonly class Migrator
{
    public function __construct(private Database $db, private string $directory) {}

    /**
     * @return list<string> the files applied by this run
     *
     * @throws DatabaseException when a file fails, with its name and the error of the database
     */
    public function migrate(): array
    {
        $done = $this->applied();
        $pending = array_diff_key($this->files(), $done);

        foreach ($pending as $name => $file) {
            $this->apply($name, $file);
        }

        return array_keys($pending);
    }

    /**
     * Runs the file and records it, in one transaction.
     */
    private function apply(string $name, string $file): void
    {
        try {
            $this->db->transaction(static fn(Database $db) => self::run($db, $name, $file));
        } catch (PDOException $error) {
            $message = sprintf('Migration "%s" failed: %s', $name, $error->getMessage());

            throw new DatabaseException($message, previous: $error);
        }
    }

    private static function run(Database $db, string $name, string $file): void
    {
        $db->execute(Files::contents($file));
        $db->insert('migrations', ['name' => $name, 'applied_at' => gmdate('Y-m-d H:i:s')]);
    }

    /**
     * @return array<string, string|null> file name => when it was applied (UTC), null while pending
     */
    public function status(): array
    {
        $done = $this->applied();

        return array_map(static fn(string $file): ?string => $done[basename($file)] ?? null, $this->files());
    }

    /**
     * @return array<array-key, string> file name => when it was applied
     */
    private function applied(): array
    {
        $this->db->execute(
            'CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(255) PRIMARY KEY, applied_at VARCHAR(32) NOT NULL)',
        );
        $rows = $this->db->select('SELECT name, applied_at FROM migrations');

        return array_filter(array_column($rows, 'applied_at', 'name'), is_string(...));
    }

    /**
     * @return array<string, string> file name => path, in name order
     */
    private function files(): array
    {
        $files = [];

        foreach (Files::matching($this->directory . '/*.sql') as $file) {
            $files[basename($file)] = $file;
        }
        ksort($files);

        return $files;
    }
}

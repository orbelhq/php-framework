<?php

declare(strict_types=1);

namespace Orbel\Database;

/**
 * Applies the SQL files of `database/migrations/` in name order (`0001_create_products.sql`),
 * each in a transaction, and records the applied ones in the `migrations` table. MySQL commits by itself on `CREATE`,
 * `ALTER` and `DROP`: there, a file that fails can leave its first statements applied.
 */
final readonly class Migrator
{
    public function __construct(private Database $db, private string $directory) {}

    /**
     * @return list<string> the files applied by this run
     */
    public function migrate(): array
    {
        $done = $this->applied();
        $applied = [];

        foreach ($this->files() as $name => $file) {
            if (isset($done[$name])) {
                continue;
            }

            $this->db->transaction(static function (Database $db) use ($file, $name): void {
                $db->execute((string) file_get_contents($file));
                $db->insert('migrations', ['name' => $name, 'applied_at' => gmdate('Y-m-d H:i:s')]);
            });
            $applied[] = $name;
        }

        return $applied;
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
        $paths = glob($this->directory . '/*.sql');
        $files = [];

        foreach ($paths === false ? [] : $paths as $file) {
            $files[basename($file)] = $file;
        }
        ksort($files);

        return $files;
    }
}

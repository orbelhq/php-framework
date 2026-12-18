<?php

declare(strict_types=1);

namespace Orbel\Database;

/**
 * Applies the SQL files of `database/migrations/` in name order (`0001_create_products.sql`),
 * each in a transaction, and records the applied ones in the `migrations` table.
 */
final readonly class Migrator
{
    public function __construct(private Database $db, private string $directory) {}

    /**
     * @return list<string> the files applied by this run
     */
    public function migrate(): array
    {
        $this->db->execute('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(255) PRIMARY KEY, applied_at VARCHAR(32) NOT NULL)');
        $done = array_column($this->db->select('SELECT name FROM migrations'), 'name');
        $applied = [];

        foreach ($this->files() as $file) {
            $name = basename($file);

            if (in_array($name, $done, true)) {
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
     * @return list<string>
     */
    private function files(): array
    {
        $files = glob($this->directory . '/*.sql');
        $files = $files === false ? [] : $files;
        sort($files);

        return $files;
    }
}

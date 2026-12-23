<?php

declare(strict_types=1);

namespace Orbel\Session;

use Orbel\Codec\Json;
use Orbel\Database\Database;
use Override;

/**
 * Keeps the sessions in the database of the API, for the machines that share it. Its table is one of your migrations,
 * the same for SQLite, PostgreSQL and MySQL:
 *
 *     CREATE TABLE sessions (id VARCHAR(64) PRIMARY KEY, content TEXT NOT NULL, expires_at BIGINT NOT NULL);
 *     CREATE INDEX sessions_expires_at ON sessions (expires_at);
 *
 * An expired session opens nothing, but its row stays until `deleteExpired()`.
 */
final readonly class DatabaseSessions implements SessionStore
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(string $key): ?array
    {
        $rows = $this->database->select(
            'SELECT content FROM sessions WHERE id = ? AND expires_at > ?',
            [self::id($key), time()],
        );
        $content = $rows[0]['content'] ?? null;

        return is_string($content) ? Json::decode($content) : null;
    }

    #[Override]
    public function set(string $key, array $value, int $seconds): void
    {
        $row = [Json::encode($value), time() + $seconds];
        $replace = $this->database->driver() === 'mysql'
            ? 'ON DUPLICATE KEY UPDATE'
            : 'ON CONFLICT (id) DO UPDATE SET';

        $this->database->run(
            "INSERT INTO sessions (id, content, expires_at) VALUES (?, ?, ?) {$replace} content = ?, expires_at = ?",
            [self::id($key), ...$row, ...$row],
        );
    }

    #[Override]
    public function delete(string $key): bool
    {
        return $this->database->run('DELETE FROM sessions WHERE id = ?', [self::id($key)]) > 0;
    }

    /**
     * Deletes the rows of the sessions whose time is over: do it now and then, on one machine or on each.
     */
    public function deleteExpired(): void
    {
        $this->database->run('DELETE FROM sessions WHERE expires_at <= ?', [time()]);
    }

    /**
     * The digits of a hash, that every database compares alike, whatever its collation.
     */
    private static function id(string $key): string
    {
        return hash('sha256', $key);
    }
}

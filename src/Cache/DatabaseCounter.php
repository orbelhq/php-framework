<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Generator;
use Orbel\Database\Database;
use Orbel\Database\ExpiredRows;
use Orbel\Database\Prunable;
use Override;
use PDOException;

/**
 * Counts in the database of the API, for the machines that share it: a `Throttle` then limits a client on all of them
 * together. Its table is one of your migrations, the same for SQLite, PostgreSQL and MySQL:
 *
 *     CREATE TABLE counters (id VARCHAR(64) PRIMARY KEY, hits BIGINT NOT NULL, expires_at BIGINT NOT NULL);
 *     CREATE INDEX counters_expires_at ON counters (expires_at);
 *
 * Set it in `bootstrap/app.php`, before `throttle()`:
 *
 *     $app->services([Counter::class => DatabaseCounter::class]);
 *
 * Each count writes a row. The workers and `orbel cache prune` delete those whose time is over. Whoever sends requests
 * chooses the keys: a family, the first word of their name, takes 10,000 new ones in each window, on all the machines
 * together.
 */
final readonly class DatabaseCounter implements Counter, Prunable
{
    public function __construct(private Database $database) {}

    /**
     * @throws CounterFullException when the key is new and its family is full
     * @throws PDOException when the database does not count
     */
    #[Override]
    public function increment(string $key, int $seconds): int
    {
        if (!$this->isCounted($key)) {
            BoundedCounter::admit($this->add(...), $key, $seconds);
        }

        return $this->add($key, $seconds);
    }

    private function isCounted(string $key): bool
    {
        $live = 'SELECT hits FROM counters WHERE id = ? AND expires_at > ?';

        return $this->database->select($live, [hash('sha256', $key), time()]) !== [];
    }

    /**
     * The row stays held from its change to its read: two requests never read the same count.
     */
    private function add(string $key, int $seconds): int
    {
        $id = hash('sha256', $key);
        $now = time();
        $add = $this->database->dialect()->upsertAs([
            'hits' => 'CASE WHEN counters.expires_at <= ? THEN 1 ELSE counters.hits + 1 END',
            'expires_at' => '?',
        ]);

        return $this->database->transaction(function (Database $database) use ($id, $now, $seconds, $add): int {
            $database->run(
                "INSERT INTO counters (id, hits, expires_at) VALUES (?, 1, ?) {$add}",
                [$id, $now + $seconds, $now, $now + $seconds],
            );

            return $this->hits($id);
        });
    }

    /**
     * Deletes the rows of the counts whose time is over, a few at a time.
     */
    public function deleteExpired(): void
    {
        $this->expired()->delete();
    }

    #[Override]
    public function pruning(): Generator
    {
        return $this->expired()->deleting();
    }

    private function expired(): ExpiredRows
    {
        return new ExpiredRows($this->database, 'counters');
    }

    private function hits(string $id): int
    {
        $hits = $this->database->select('SELECT hits FROM counters WHERE id = ?', [$id])[0]['hits'] ?? 0;

        return is_numeric($hits) ? (int) $hits : 0;
    }
}

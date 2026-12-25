<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;

/**
 * Lets one process migrate at a time, and bounds how long its statements wait for the tables: an `ALTER TABLE` that
 * waits behind a long transaction makes every later query of the API wait behind it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MigrationLock
{
    /** The name of the lock of MySQL, and its number for PostgreSQL. */
    private const string NAME = 'orbel.migrations';

    /** The time between two questions about the lock, in microseconds. */
    private const int PAUSE = 100_000;

    /** How long a statement of a migration waits for a table, in seconds. */
    private const int TABLE_WAIT = 5;

    /**
     * @param int $wait how long to wait for the migrations of another process, in seconds
     */
    public function __construct(private Database $database, private int $wait = 60) {}

    /**
     * Runs the work while no other process migrates. SQLite needs no lock of its own: the transaction of each file
     * holds its write lock.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     *
     * @throws DatabaseException when another process migrates for too long
     */
    public function hold(Closure $work): mixed
    {
        try {
            $this->take(microtime(true) + $this->wait);
            $this->waitForTables(self::TABLE_WAIT);

            return $work();
        } finally {
            $this->release();
        }
    }

    /**
     * Runs the work with no bound on its waits, for a statement that makes nobody wait while it does, such as `CREATE
     * INDEX CONCURRENTLY`, and that a timeout would leave half done.
     *
     * @param Closure(): bool $work
     */
    public function patiently(Closure $work): bool
    {
        $this->waitForTables(0);

        try {
            return $work();
        } finally {
            $this->waitForTables(self::TABLE_WAIT);
        }
    }

    /**
     * No migration has a limit of time of its own, which the user of the database may have.
     *
     * @param int $seconds 0 for no bound
     */
    private function waitForTables(int $seconds): void
    {
        match ($this->database->dialect()) {
            Dialect::Sqlite => null,
            Dialect::Postgres => $this->database->runScript(
                sprintf('SET lock_timeout = %d; SET statement_timeout = 0', $seconds * 1000),
            ),
            Dialect::Mysql => $this->database->runScript(
                sprintf('SET SESSION lock_wait_timeout = %s', $seconds === 0 ? 'DEFAULT' : $seconds),
            ),
        };
    }

    /**
     * Asks again until the lock is free. A statement that waits for it on the server is one that `CREATE INDEX
     * CONCURRENTLY` waits for, in the process that has the lock: PostgreSQL would stop one of the two.
     */
    private function take(float $deadline): void
    {
        while (!$this->isTaken()) {
            if (microtime(true) >= $deadline) {
                throw new DatabaseException('Another process has been applying the migrations for too long.');
            }

            usleep(self::PAUSE);
        }
    }

    private function isTaken(): bool
    {
        $sql = match ($this->database->dialect()) {
            Dialect::Sqlite => 'SELECT 1 AS held',
            Dialect::Postgres => sprintf('SELECT pg_try_advisory_lock(%d)::int AS held', crc32(self::NAME)),
            Dialect::Mysql => sprintf("SELECT GET_LOCK('%s', 0) AS held", self::NAME),
        };

        return in_array($this->database->select($sql)[0]['held'] ?? null, [1, '1'], true);
    }

    /**
     * Gives the lock back, if this session has it, and the settings of the session with it.
     */
    private function release(): void
    {
        match ($this->database->dialect()) {
            Dialect::Sqlite => null,
            Dialect::Postgres => $this->database->runScript(sprintf(
                'SELECT pg_advisory_unlock(%d); RESET lock_timeout; RESET statement_timeout',
                crc32(self::NAME),
            )),
            Dialect::Mysql => $this->database->runScript(sprintf(
                "DO RELEASE_LOCK('%s'); SET SESSION lock_wait_timeout = DEFAULT",
                self::NAME,
            )),
        };
    }
}

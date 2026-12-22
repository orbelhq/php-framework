<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use PDO;
use PDOException;
use Throwable;

/**
 * The connection of a `Database`, opened by its first statement. A worker serves requests for days with the same one,
 * which the server may close meanwhile: after `recheck()`, the next statement first asks whether the connection still
 * answers, and opens another one if not. No statement ever runs twice. It also begins and ends the transactions.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Connection
{
    private ?PDO $pdo = null;

    private bool $mustBeChecked = false;

    /**
     * @param Closure(): PDO $connect
     */
    public function __construct(private readonly Closure $connect) {}

    public function recheck(): void
    {
        $this->mustBeChecked = true;
    }

    public function pdo(): PDO
    {
        if ($this->mustBeChecked) {
            $this->forgetIfLost();
        }

        return $this->pdo ??= $this->open();
    }

    /**
     * The name of the PDO driver: `sqlite`, `pgsql` or `mysql`.
     */
    public function driver(): string
    {
        $driver = $this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);

        return is_string($driver) ? $driver : '';
    }

    /**
     * Runs the work in a transaction, or in the one already open: see Database::transaction().
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     */
    public function transaction(Closure $work): mixed
    {
        return $this->within($work, $this->pdo()->beginTransaction(...));
    }

    /**
     * Runs the work, which writes what it reads, in a transaction or in the one already open. SQLite takes its only
     * lock, the one of the whole database, at the first write of a transaction: of two that read then write, the
     * second is refused (`database is locked`). BEGIN IMMEDIATE takes it at the start, so the second waits for the
     * first, as it waits for a locked row on PostgreSQL and MySQL, as long as the timeout of PDO, 60 seconds by
     * default. In a transaction already open, which took no lock at its start, the second
     * of two such works is refused (`database is locked`) instead of waiting.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     */
    public function writing(Closure $work): mixed
    {
        return $this->within($work, $this->beginWriting(...));
    }

    /**
     * @template R
     *
     * @param Closure(): R $work
     * @param Closure(): mixed $begin
     *
     * @return R
     */
    private function within(Closure $work, Closure $begin): mixed
    {
        return $this->pdo()->inTransaction() ? $work() : $this->inNewTransaction($work, $begin);
    }

    /**
     * @template R
     *
     * @param Closure(): R $work
     * @param Closure(): mixed $begin
     *
     * @return R
     */
    private function inNewTransaction(Closure $work, Closure $begin): mixed
    {
        $begin();

        try {
            $result = $work();
            $this->end(commit: true);

            return $result;
        } catch (Throwable $error) {
            $this->end(commit: false);

            throw $error;
        }
    }

    private function beginWriting(): void
    {
        if ($this->driver() === 'sqlite') {
            $this->pdo()->exec('BEGIN IMMEDIATE');

            return;
        }

        $this->pdo()->beginTransaction();
    }

    /**
     * Commits or rolls back the open transaction. MySQL commits by itself on CREATE, ALTER and DROP: there is then
     * no transaction left to end.
     */
    private function end(bool $commit): void
    {
        $pdo = $this->pdo();

        if ($pdo->inTransaction()) {
            $commit ? $pdo->commit() : $pdo->rollBack();
        }
    }

    private function forgetIfLost(): void
    {
        $this->mustBeChecked = false;

        try {
            $this->pdo?->query('SELECT 1');
        } catch (PDOException) {
            $this->pdo = null;
        }
    }

    private function open(): PDO
    {
        $pdo = ($this->connect)();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }
}

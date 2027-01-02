<?php

declare(strict_types=1);

namespace Orbel\Persistence\Transaction;

use Closure;
use DateTimeImmutable;
use LogicException;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Override;
use Throwable;

/** @internal */
final class Transaction implements Source
{
    private const int TRIES = 3;

    private const int MAX_WAIT = 50_000;

    /** Two names can share a slot: they wait for each other. */
    private const int SLOTS = 1_024;

    public private(set) bool $isOpen = false;

    private bool $hasBegun = false;

    private Isolation $isolation = Isolation::ReadCommitted;

    /** After an error nothing more is sent nor stored, even when the code goes on: MySQL would store half of it. */
    private ?DatabaseError $broken = null;

    private ?string $changed = null;

    private ?int $expected = null;

    private readonly TransactionHooks $hooks;

    public function __construct(private readonly Connection $connection)
    {
        $this->hooks = new TransactionHooks();
    }

    /**
     * Two transactions can wait for each other: the one that the database cancelled starts again.
     *
     * @template T
     * @param Closure(): T $work
     * @param ?int $expected the version that the caller read
     * @return T
     */
    public function run(Closure $work, Isolation $isolation = Isolation::ReadCommitted, ?int $expected = null): mixed
    {
        if ($this->isOpen) {
            throw new LogicException('This is already one transaction: everything in it is stored together (T15).');
        }

        [$this->isolation, $this->expected] = [$isolation, $expected];

        $result = new Retry(Failure::Deadlock, self::TRIES, self::MAX_WAIT)->run(fn(): mixed => $this->once($work));
        $this->hooks->committed();

        return $result;
    }

    #[Override]
    public function rows(Statement $statement): array
    {
        return $this->guarded(fn(): array => $this->connection->rows($statement));
    }

    public function currentTime(): DateTimeImmutable
    {
        return $this->guarded($this->connection->currentTime(...));
    }

    public function lock(string $name): void
    {
        $slot = self::slot($name);

        // PostgreSQL only sees a change: one that reads an older moment then starts again.
        if ($this->execute('UPDATE transaction_locks SET slot = slot WHERE slot = ?', $slot) === 0) {
            throw self::withoutLine($slot);
        }
    }

    /** @return bool false at once when another transaction holds it. `SERIALIZABLE` needs the change of `lock`. */
    public function tryToLock(string $name): bool
    {
        [$sql, $slot] = ['SELECT slot FROM transaction_locks WHERE slot = ?', self::slot($name)];
        $isMine = $this->rowsForUpdateSkipLocked($sql, $slot) !== [];

        return $isMine || $this->rows(Statement::of($sql, [$slot])) !== [] ? $isMine : throw self::withoutLine($slot);
    }

    private static function slot(string $name): int
    {
        return crc32($name) % self::SLOTS;
    }

    private static function withoutLine(int $slot): LogicException
    {
        return new LogicException("The table transaction_locks has no line {$slot}, so nothing is locked.");
    }

    /** @return list<string> */
    public function tableNames(): array
    {
        $names = Statement::of($this->connection->engine->tableNames(), []);

        return array_map(static fn(Row $row): string => $row->text('name'), $this->rows($names));
    }

    /** @return list<Row> */
    public function rowsForUpdate(string $sql, mixed ...$values): array
    {
        return $this->rows(Statement::of("{$sql}\n" . $this->connection->engine->forUpdate(), array_values($values)));
    }

    /** @return list<Row> without the lines that another transaction holds */
    public function rowsForUpdateSkipLocked(string $sql, mixed ...$values): array
    {
        $lock = $this->connection->engine->forUpdateSkipLocked();

        return $this->rows(Statement::of("{$sql}\n{$lock}", array_values($values)));
    }

    /** @return int how many lines it found */
    public function execute(string $sql, mixed ...$values): int
    {
        return $this->guarded(fn(): int => $this->connection->execute(Statement::of($sql, array_values($values))));
    }

    public function insertOrIgnore(string $sql, mixed ...$values): bool
    {
        $statement = Statement::of($this->connection->engine->insertOrIgnore($sql), array_values($values));

        return $this->guarded(fn(): int => $this->connection->execute($statement)) === 1;
    }

    /** @param Closure(): void $undo puts back what an object in memory said before this transaction */
    public function onRollback(Closure $undo): void
    {
        $this->hooks->onRollback($undo);
    }

    /** @param Closure(): void $work it runs once the action succeeded, and nothing is stored when it fails */
    public function beforeCommit(Closure $work): void
    {
        if (!$this->isOpen) {
            throw new LogicException('Nothing is being stored, so nothing precedes it.');
        }

        $this->hooks->beforeCommit($work);
    }

    /** @param Closure(): void $work it runs once everything is stored, and can open a new transaction */
    public function afterCommit(Closure $work): void
    {
        if (!$this->isOpen) {
            throw new LogicException('Nothing is being stored, so nothing follows it.');
        }

        $this->hooks->afterCommit($work);
    }

    public function registerChange(string $thing, int $version): void
    {
        if ($this->changed === null && $this->expected !== null && $this->expected !== $version) {
            throw new StaleObject("{$thing} has the version {$version}, and the caller read {$this->expected}.", true);
        }

        $this->changed ??= $thing;

        if ($this->changed !== $thing) {
            throw new LogicException(
                "One action changes one thing: this one changed {$this->changed}, then {$thing}. "
                . 'Let the other one listen to an event, or name what ties them, such as a transfer (C5).',
            );
        }
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function guarded(Closure $work): mixed
    {
        if (!$this->isOpen) {
            throw new LogicException(
                'A repository works inside of an action that writes. A read uses the queries of its domain (T1).',
            );
        }

        if ($this->broken !== null) {
            throw $this->broken;
        }

        try {
            if (!$this->hasBegun) {
                $this->connection->begin($this->isolation);
                $this->hasBegun = true;
            }

            return $work();
        } catch (DatabaseError $error) {
            $this->broken = $error;

            throw $error;
        }
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function once(Closure $work): mixed
    {
        [$this->isOpen, $this->hasBegun, $this->broken, $this->changed] = [true, false, null, null];

        try {
            $result = $work();
            $this->commit();

            return $result;
        } catch (Throwable $failure) {
            $this->rollBack();

            throw $failure;
        } finally {
            $this->isOpen = false;
        }
    }

    /** For a program that was interrupted anywhere: the database undoes what this connection had begun. */
    public function abandon(): void
    {
        $this->isOpen = false;
        $this->connection->close();
        $this->hooks->rolledBack();
    }

    private function rollBack(): void
    {
        if ($this->hasBegun || $this->broken !== null) {
            $this->connection->rollBack();
        }

        $this->hooks->rolledBack();
    }

    private function commit(): void
    {
        if ($this->broken !== null) {
            throw $this->broken;
        }

        if ($this->expected !== null && $this->changed === null) {
            throw new LogicException(
                'This action corrects or removes a thing, and saved nothing. '
                . 'Save it, even when nothing changed (P6).',
            );
        }

        $this->hooks->committing();

        if ($this->hasBegun) {
            $this->store();
        }
    }

    private function store(): void
    {
        try {
            $this->connection->commit();
        } catch (DatabaseError $error) {
            throw $error->failure === Failure::ConnectionLost
                ? new DatabaseError(Failure::CommitUnknown, $error->cause, 'COMMIT')
                : $error;
        }
    }
}

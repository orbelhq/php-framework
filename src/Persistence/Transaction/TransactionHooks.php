<?php

declare(strict_types=1);

namespace Orbel\Persistence\Transaction;

use Closure;
use Orbel\Observability\Log;
use Throwable;

/**
 * The work that waits for the end of a transaction.
 *
 * @internal
 */
final class TransactionHooks
{
    /** @var list<Closure(): void> */
    private array $beforeCommit = [];

    /** @var list<Closure(): void> */
    private array $afterCommit = [];

    /** @var list<Closure(): void> */
    private array $onRollback = [];

    /** @param Closure(): void $work */
    public function beforeCommit(Closure $work): void
    {
        $this->beforeCommit[] = $work;
    }

    /** @param Closure(): void $work */
    public function afterCommit(Closure $work): void
    {
        $this->afterCommit[] = $work;
    }

    /** @param Closure(): void $undo */
    public function onRollback(Closure $undo): void
    {
        $this->onRollback[] = $undo;
    }

    public function committing(): void
    {
        array_map(static fn(Closure $work) => $work(), $this->beforeCommit);
    }

    public function committed(): void
    {
        $works = $this->afterCommit;
        $this->clear();
        array_map(self::follow(...), $works);
    }

    public function rolledBack(): void
    {
        $undoings = array_reverse($this->onRollback);
        $this->clear();
        array_map(static fn(Closure $undo) => $undo(), $undoings);
    }

    private function clear(): void
    {
        [$this->beforeCommit, $this->afterCommit, $this->onRollback] = [[], [], []];
    }

    /**
     * Everything is stored, so the caller never receives this error.
     *
     * @param Closure(): void $work
     */
    private static function follow(Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $error) {
            Log::exception($error);
        }
    }
}

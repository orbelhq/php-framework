<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement;
use Orbel\Persistence\Transaction;
use Throwable;

/**
 * Empties the tables of the core each minute, in one program at a time: a worker or a server (P21).
 *
 * @internal
 */
final readonly class Cleaning
{
    /** The name of an action begins with a capital letter, so none has this one. */
    private const string NAME = 'cleaning';

    private const string INTERVAL = '1 minute';

    /** With the batch that began just before, it stays under the interval: two programs never clean together. */
    private const int MOST_SECONDS = 10;

    /** A server needs its thread for the next caller. */
    private const int MOST_SECONDS_OF_A_SERVER = 1;

    private const int SECONDS_BETWEEN_TWO_LOOKS = 10;

    /** @param list<OldRows> $tables */
    public function __construct(
        private Source $database,
        private Engine $engine,
        private Transaction $transaction,
        private array $tables,
    ) {}

    public function runWhenDue(): void
    {
        $this->cleanWhenDue(self::MOST_SECONDS);
    }

    /** One thread looks for the whole server, and its caller already has an answer. */
    public function runAfterAnAnswer(): void
    {
        if (!apcu_add('orbel:cleaning', true, self::SECONDS_BETWEEN_TWO_LOOKS)) {
            return;
        }

        try {
            $this->cleanWhenDue(self::MOST_SECONDS_OF_A_SERVER);
        } catch (Throwable $error) {
            Log::exception($error);
        }
    }

    private function cleanWhenDue(int $mostSeconds): void
    {
        if (!$this->isDue() || !$this->take()) {
            return;
        }

        $end = hrtime(true) + $mostSeconds * 1_000_000_000;
        $tables = $this->tables;

        // One batch of each in turn, so a very large table does not keep all the time for itself.
        while ($tables !== []) {
            $tables = array_filter(
                $tables,
                fn(OldRows $table): bool => hrtime(true) < $end && $this->removeBatch($table),
            );
        }
    }

    /** A table that fails does not keep the others from being cleaned. */
    private function removeBatch(OldRows $table): bool
    {
        try {
            return $table->removeBatch($this->transaction);
        } catch (DatabaseError $error) {
            Log::exception($error);

            return false;
        }
    }

    /** Nothing is locked, because most looks find nothing to do. */
    private function isDue(): bool
    {
        $now = $this->engine->currentTime();
        $later = Statement::of("SELECT name FROM scheduled_tasks WHERE name = ? AND next_at > {$now}", [self::NAME]);

        return $this->database->rows($later) === [];
    }

    /** @return bool false when another program does it */
    private function take(): bool
    {
        return $this->transaction->run(function (): bool {
            $now = $this->transaction->currentTime();
            $next = $now->modify('+' . self::INTERVAL);

            return $this->transaction->insertOrIgnore(
                'INSERT INTO scheduled_tasks (name, recurrence, next_at) VALUES (?, ?, ?)',
                self::NAME,
                self::INTERVAL,
                $next,
            ) || $this->transaction->execute(
                'UPDATE scheduled_tasks SET next_at = ? WHERE name = ? AND next_at <= ?',
                $next,
                self::NAME,
                $now,
            ) === 1;
        });
    }
}

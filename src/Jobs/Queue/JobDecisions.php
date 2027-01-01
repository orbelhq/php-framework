<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;

/**
 * What a person decides about a job that failed (F11, F24).
 *
 * @internal
 */
final readonly class JobDecisions
{
    private const int JOBS_AT_ONCE = 500;

    private const string NOT_IN_PROGRESS = '(available_at IS NULL OR unfinished_attempts = 0 OR available_at <= ?)';

    /** The number of attempts stays: an older one that wakes up must change nothing. */
    private const string RETRY = 'UPDATE background_jobs SET available_at = ?, failures = 0, unfinished_attempts = 0, '
        . 'first_attempt_at = NULL WHERE id IN (?) AND attempts > 0 AND ' . self::NOT_IN_PROGRESS;

    private const string DISCARD = 'DELETE FROM background_jobs WHERE id IN (?) AND ' . self::NOT_IN_PROGRESS;

    private const string THESE = 'SELECT id FROM background_jobs WHERE id IN (?)';

    private const string NEXT = <<<'SQL'
        SELECT id FROM background_jobs
        WHERE action = ? AND event = ? AND available_at IS NULL AND id > ? ORDER BY id LIMIT ?
        SQL;

    public function __construct(private Transaction $transaction) {}

    /** @return bool false for a job that never failed, or that a worker does now */
    public function retry(string $id): bool
    {
        return $this->transaction->run(fn(): int => $this->retryThese([$id])) === 1;
    }

    /** @return int how many were set aside */
    public function retryAll(JobGroup $group): int
    {
        [$count, $ids] = [0, ['']];

        do {
            $ids = $this->transaction->run(fn(): array => $this->idsAfter(array_last($ids), $group));
            $count += $ids === [] ? 0 : $this->transaction->run(fn(): int => $this->retryThese($ids));
        } while (count($ids) === self::JOBS_AT_ONCE);

        return $count;
    }

    /** @return bool false when there is no such job, or when a worker does it now */
    public function discard(string $id): bool
    {
        return $this->transaction->run(
            fn(): int => $this->transaction->execute(
                self::DISCARD,
                $this->withoutThoseOfAWorker([$id]),
                $this->transaction->currentTime(),
            ),
        ) === 1;
    }

    /** @return list<string> */
    private function idsAfter(string $id, JobGroup $group): array
    {
        $next = Statement::of(self::NEXT, [$group->action, $group->event, $id, self::JOBS_AT_ONCE]);

        return self::ids($this->transaction->rows($next));
    }

    /**
     * A worker holds the line of its job until the end.
     *
     * @param non-empty-list<string> $ids
     * @return list<string>
     */
    private function withoutThoseOfAWorker(array $ids): array
    {
        return self::ids($this->transaction->rowsForUpdateSkipLocked(self::THESE, $ids));
    }

    /**
     * @param list<Row> $rows
     * @return list<string>
     */
    private static function ids(array $rows): array
    {
        return array_map(static fn(Row $row): string => $row->text('id'), $rows);
    }

    /** @param non-empty-list<string> $ids */
    private function retryThese(array $ids): int
    {
        $now = $this->transaction->currentTime();

        return $this->transaction->execute(self::RETRY, $now, $this->withoutThoseOfAWorker($ids), $now);
    }
}

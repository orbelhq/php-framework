<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use DateTimeImmutable;
use Orbel\Persistence\Statement;
use Orbel\Persistence\Transaction;

/** @internal */
final readonly class JobQueue
{
    private const string RUNNING = <<<'SQL'
        SELECT COUNT(*) AS total FROM background_jobs
        WHERE action = ? AND event = ? AND available_at > ? AND available_at <= ? AND unfinished_attempts > 0
        SQL;

    private const string TAKE = <<<'SQL'
        UPDATE background_jobs SET attempts = ?, unfinished_attempts = ?, first_attempt_at = ?, available_at = ?
        WHERE id = ?
        SQL;

    public function __construct(private Transaction $transaction) {}

    /** @return ?Job null when the other workers took them all */
    public function take(Listen $listener): ?Job
    {
        return $this->transaction->run(fn(): ?Job => $this->isFull($listener) ? null : $this->takeFirst($listener));
    }

    private function takeFirst(Listen $listener): ?Job
    {
        $now = $this->transaction->currentTime();
        $first = WaitingJobs::first('job.*', '?');
        $rows = $this->transaction->rowsForUpdateSkipLocked($first, $listener->name, $listener->event, $now);

        if ($rows === []) {
            return null;
        }

        $job = Job::taken($rows[0], $now);
        $this->transaction->execute(
            self::TAKE,
            $job->attempt->number,
            $job->attempt->unfinished,
            $job->attempt->firstAt,
            self::endOfReservation($listener, $now),
            $job->id,
        );

        return $job;
    }

    /** On all the workers: they count one after the other. */
    private function isFull(Listen $listener): bool
    {
        if ($listener->mostAtOnce === null) {
            return false;
        }

        $this->transaction->lock("concurrency of {$listener->name} {$listener->event}");
        $now = $this->transaction->currentTime();
        $running = Statement::of(
            self::RUNNING,
            [$listener->name, $listener->event, $now, self::endOfReservation($listener, $now)],
        );

        return (array_first($this->transaction->rows($running))?->integer('total') ?? 0) >= $listener->mostAtOnce;
    }

    /** The attempt is over, or interrupted, before another worker can take the same job (F5). */
    private static function endOfReservation(Listen $listener, DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('+' . self::reservedMilliseconds($listener) . ' milliseconds');
    }

    public static function reservedMilliseconds(Listen $listener): int
    {
        return $listener->timeoutSeconds * 1_500;
    }

    /** @return bool false when another worker took this job in the meantime */
    public function remove(Job $job): bool
    {
        $sql = 'DELETE FROM background_jobs WHERE id = ? AND attempts = ?';

        return $this->transaction->execute($sql, $job->id, $job->attempt->number) === 1;
    }

    /** @param NextAttempt $next what a job that did not succeed becomes */
    public function giveBack(Job $job, NextAttempt $next): void
    {
        $this->transaction->run(function () use ($job, $next): void {
            $this->transaction->execute(
                'UPDATE background_jobs SET unfinished_attempts = 0, failures = ?, available_at = ? '
                . 'WHERE id = ? AND attempts = ?',
                $job->attempt->failures + (int) $next->countsAFailure,
                $next->after($this->transaction->currentTime()),
                $job->id,
                $job->attempt->number,
            );
        });
    }
}

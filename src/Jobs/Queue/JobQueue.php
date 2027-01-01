<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use DateTimeImmutable;
use Orbel\Application\Json;
use Orbel\Domain\Uuid7;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Execution\Job;
use Orbel\Jobs\Execution\JobInterrupted;
use Orbel\Jobs\Execution\NextAttempt;
use Orbel\Observability\Log;
use Orbel\Persistence\Aggregate\TableWriter;
use Orbel\Persistence\Statement\ColumnValue;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;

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

    /**
     * Asks an action to run soon, once for each payload.
     *
     * @param string $event what asks for it
     * @param list<array<string, DateTimeImmutable|int|string>> $payloads
     */
    public function add(DeclaredJob $declared, string $event, array $payloads): void
    {
        $now = ColumnValue::plain($this->transaction->currentTime());
        $common = [
            'event' => $event,
            'action' => $declared->name,
            'domain' => $declared->domain,
            'trace' => Log::traceparent(),
            'position' => 0,
            'occurred_at' => $now,
            'available_at' => $now,
        ];

        new TableWriter($this->transaction, 'background_jobs')->insert(array_map(static fn(array $payload): array => [
            'id' => Uuid7::next(),
            'event_id' => Uuid7::next(),
            'payload' => Json::write((object) $payload),
        ] + $common, $payloads));
    }

    /** @return ?Job null when the other workers took them all */
    public function take(DeclaredJob $declared): ?Job
    {
        return $this->transaction->run(fn(): ?Job => $this->isFull($declared) ? null : $this->takeFirst($declared));
    }

    private function takeFirst(DeclaredJob $declared): ?Job
    {
        $now = $this->transaction->currentTime();
        $first = WaitingJobs::first('job.*', '?');
        $rows = $this->transaction->rowsForUpdateSkipLocked($first, $declared->name, $declared->event, $now);

        if ($rows === []) {
            return null;
        }

        $job = Job::taken($rows[0], $now);
        $this->transaction->execute(
            self::TAKE,
            $job->attempt->number,
            $job->attempt->unfinished,
            $job->attempt->firstAt,
            self::endOfReservation($declared, $now),
            $job->id,
        );

        return $job;
    }

    /** On all the workers: they count one after the other. */
    private function isFull(DeclaredJob $declared): bool
    {
        if ($declared->mostAtOnce === null) {
            return false;
        }

        // Another worker counts, or the project holds this slot: the other listeners do not wait for it (F18).
        if (!$this->transaction->tryToLock("concurrency of {$declared->name} {$declared->event}")) {
            return true;
        }

        $now = $this->transaction->currentTime();
        $running = Statement::of(
            self::RUNNING,
            [$declared->name, $declared->event, $now, self::endOfReservation($declared, $now)],
        );

        return (array_first($this->transaction->rows($running))?->integer('total') ?? 0) >= $declared->mostAtOnce;
    }

    /** The attempt is over, or interrupted, before another worker can take the same job (F5). */
    private static function endOfReservation(DeclaredJob $declared, DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('+' . self::reservedMilliseconds($declared) . ' milliseconds');
    }

    public static function reservedMilliseconds(DeclaredJob $declared): int
    {
        return $declared->timeoutSeconds * 1_500;
    }

    /**
     * Before each call, so that a worker that dies does not make another service do the same thing (B37).
     *
     * @param array<string> $services by the number or the name of the call
     */
    public function noteServices(Job $job, array $services): void
    {
        $sql = 'UPDATE background_jobs SET called_services = ? WHERE id = ? AND attempts = ?';
        $note = Json::write((object) $services);
        $isMine = $this->transaction->run(
            fn(): bool => $this->transaction->execute($sql, $note, $job->id, $job->attempt->number) === 1,
        );

        if (!$isMine) {
            throw new JobInterrupted('Another worker took this job in the meantime.');
        }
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

<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use InvalidArgumentException;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Schedule;
use Orbel\Persistence\Row;
use Orbel\Persistence\Transaction\Transaction;

/**
 * What a person asks a worker to do before its time.
 *
 * @internal
 */
final readonly class RequestedRuns
{
    private const int JOBS_AT_ONCE = 500;

    private const string PLANNED = 'SELECT id FROM background_jobs '
        . 'WHERE action = ? AND event IN (?) AND attempts = 0 AND available_at > ? ORDER BY available_at LIMIT '
        . self::JOBS_AT_ONCE;

    /**
     * @param list<Schedule> $schedules
     * @param list<Listen> $listeners
     */
    public function __construct(
        private Transaction $transaction,
        private array $schedules,
        private array $listeners,
    ) {}

    /** @return int how many jobs no longer wait for their time */
    public function start(string $action): int
    {
        $schedule = array_find($this->schedules, static fn(Schedule $schedule): bool => $schedule->name === $action);
        $events = $this->eventsThatItAnswersLater($action);

        if ($schedule === null && $events === []) {
            throw new InvalidArgumentException("No schedule and no listener with after() is named \"{$action}\" (F1).");
        }

        return ($schedule === null ? 0 : $this->startSchedule($schedule))
            + ($events === [] ? 0 : $this->startPlanned($action, $events));
    }

    private function startSchedule(Schedule $schedule): int
    {
        $isQueued = $this->transaction->run(
            fn(): bool => new ScheduledJobs($this->transaction)
                ->replace($schedule, $this->transaction->currentTime()),
        );

        return $isQueued ? 1 : throw new InvalidArgumentException(
            "{$schedule->name} still runs, and never runs twice at the same time (F14).",
        );
    }

    /** @param non-empty-list<string> $events */
    private function startPlanned(string $action, array $events): int
    {
        $count = 0;

        do {
            $started = $this->transaction->run(fn(): int => $this->startSome($action, $events));
            $count += $started;
        } while ($started === self::JOBS_AT_ONCE);

        return $count;
    }

    /** @return list<string> */
    private function eventsThatItAnswersLater(string $action): array
    {
        $listeners = array_filter(
            $this->listeners,
            static fn(Listen $listener): bool => $listener->name === $action && $listener->delaySeconds > 0,
        );

        return array_column($listeners, 'event');
    }

    /** @param non-empty-list<string> $events */
    private function startSome(string $action, array $events): int
    {
        $now = $this->transaction->currentTime();
        $jobs = $this->transaction->rowsForUpdateSkipLocked(self::PLANNED, $action, $events, $now);

        return $jobs === [] ? 0 : $this->transaction->execute(
            'UPDATE background_jobs SET available_at = ? WHERE id IN (?)',
            $now,
            array_map(static fn(Row $job): string => $job->text('id'), $jobs),
        );
    }
}

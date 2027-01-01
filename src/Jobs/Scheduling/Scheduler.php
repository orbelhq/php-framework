<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use DateTimeImmutable;
use Orbel\Jobs\Schedule;
use Orbel\Observability\Log;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;

/**
 * Puts a schedule in the queue when its time comes. All the workers look, and one does it (F13).
 *
 * @internal
 */
final readonly class Scheduler
{
    private const string TASKS = 'SELECT name, recurrence, next_at FROM scheduled_tasks WHERE name IN (?)';

    /** @param list<Schedule> $schedules */
    public function __construct(private Source $database, private Transaction $transaction, private array $schedules) {}

    public function queueDue(DateTimeImmutable $now): void
    {
        if ($this->schedules === []) {
            return;
        }

        $tasks = $this->tasks();

        foreach ($this->schedules as $schedule) {
            $task = $tasks[$schedule->name] ?? null;

            if ($task === null) {
                $this->transaction->run(fn() => $this->register($schedule));
            } elseif (self::isToChange($task, $schedule, $now)) {
                $this->transaction->run(fn() => $this->change($schedule));
            }
        }
    }

    /** @return array<string, Row> by name. Nothing is locked, because most looks find nothing to do. */
    private function tasks(): array
    {
        $rows = $this->database->rows(Statement::of(self::TASKS, [array_column($this->schedules, 'name')]));

        return array_column(array_map(static fn(Row $row): array => [$row->text('name'), $row], $rows), 1, 0);
    }

    private static function isToChange(Row $task, Schedule $schedule, DateTimeImmutable $now): bool
    {
        return $task->text('recurrence') !== $schedule->recurrence->text
            || $task->time('next_at') <= $now
            || self::isTooFar($task, $schedule, $now);
    }

    /** The clock of the database was ahead, then went back. By less than one time, it would run twice (F13). */
    private static function isTooFar(Row $task, Schedule $schedule, DateTimeImmutable $now): bool
    {
        $next = $schedule->recurrence->nextAfter($now);

        return $task->time('next_at') > $schedule->recurrence->nextAfter($next);
    }

    /** A new task begins with its next time: the ones before it are not missed. */
    private function register(Schedule $schedule): void
    {
        $this->transaction->insertOrIgnore(
            'INSERT INTO scheduled_tasks (name, recurrence, next_at) VALUES (?, ?, ?)',
            $schedule->name,
            $schedule->recurrence->text,
            $schedule->recurrence->nextAfter($this->transaction->currentTime()),
        );
    }

    private function change(Schedule $schedule): void
    {
        $now = $this->transaction->currentTime();
        $task = array_first($this->transaction->rowsForUpdateSkipLocked(self::TASKS, [$schedule->name]));

        // Another worker does it, or has just done it.
        if ($task === null || !self::isToChange($task, $schedule, $now)) {
            return;
        }

        $this->transaction->execute(
            'UPDATE scheduled_tasks SET recurrence = ?, next_at = ? WHERE name = ?',
            $schedule->recurrence->text,
            $schedule->recurrence->nextAfter($now),
            $schedule->name,
        );

        if ($task->time('next_at') <= $now) {
            $this->queue($schedule, self::lastTime($task, $schedule, $now));
        }
    }

    /** @return DateTimeImmutable for a schedule that changed, the only time of the old one that is known */
    private static function lastTime(Row $task, Schedule $schedule, DateTimeImmutable $now): DateTimeImmutable
    {
        return $task->text('recurrence') === $schedule->recurrence->text
            ? $schedule->recurrence->lastUntil($now)
            : $task->time('next_at');
    }

    /** After a stop, only the last time that came is caught up (F15). */
    private function queue(Schedule $schedule, DateTimeImmutable $time): void
    {
        if (!new ScheduledJobs($this->transaction)->replace($schedule, $time)) {
            $this->transaction->afterCommit(static fn() => Log::warn(
                'schedule.skipped',
                'A task is skipped, because the one before still runs',
                ['job.action' => $schedule->name],
            ));
        }
    }
}

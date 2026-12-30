<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use DateTimeImmutable;
use Orbel\Application\Json;
use Orbel\Domain\Uuid7;
use Orbel\Observability\Log;
use Orbel\Persistence\ColumnValue;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement;
use Orbel\Persistence\TableWriter;
use Orbel\Persistence\Transaction;
use RuntimeException;

/**
 * The lines of the queue that come from a schedule.
 *
 * @internal
 */
final readonly class ScheduledJobs
{
    private const string SAME_TASK = 'SELECT id FROM background_jobs '
        . 'WHERE action = ? AND event = ? AND available_at IS NOT NULL';

    public function __construct(private Transaction $transaction) {}

    /** @return bool false when the one before still runs (F14) */
    public function replace(Schedule $schedule, DateTimeImmutable $time): bool
    {
        $this->transaction->lock("schedule {$schedule->name}");
        // The other order would see a job that ends between the two as one that still runs.
        $waiting = $this->transaction->rowsForUpdateSkipLocked(
            self::SAME_TASK . ' AND (unfinished_attempts = 0 OR available_at <= ?)',
            $schedule->name,
            Schedule::TIME,
            $this->transaction->currentTime(),
        );
        $all = $this->transaction->rows(Statement::of(self::SAME_TASK, [$schedule->name, Schedule::TIME]));

        if (count($waiting) < count($all)) {
            return false;
        }

        $this->transaction->execute('DELETE FROM background_jobs WHERE id IN (?)', array_map(
            static fn(Row $row): string => $row->text('id'),
            $waiting,
        ));
        $this->add($schedule, Schedule::TIME, [['scheduledFor' => $time]]);

        return true;
    }

    /** After a crash, the next try begins after these items: another worker perhaps did some of them already (F13). */
    public function move(Schedule $schedule, ListingProgress $before, ListingProgress $after): void
    {
        $moved = $this->transaction->execute(
            'UPDATE background_jobs SET payload = ? WHERE action = ? AND event = ? AND payload = ?',
            Json::write((object) $after->payload()),
            $schedule->name,
            Schedule::TIME,
            Json::write((object) $before->payload()),
        );

        if ($moved !== 1) {
            throw new RuntimeException("Another worker lists the items of {$schedule->name} at the same time.");
        }
    }

    /** @param list<array<string, DateTimeImmutable|string>> $payloads */
    public function add(Schedule $schedule, string $event, array $payloads): void
    {
        $now = ColumnValue::plain($this->transaction->currentTime());
        $common = [
            'event' => $event,
            'action' => $schedule->name,
            'domain' => $schedule->domain,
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
}

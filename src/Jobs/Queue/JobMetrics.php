<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;

/**
 * Whether the background work goes on. The database says it, so it is right even when no worker lives.
 *
 * @internal
 */
final readonly class JobMetrics
{
    /**
     * A job waits from the moment when it was due, then from its first attempt. One that is due later does not wait
     * yet. Each look reads all the jobs.
     */
    private const string COUNT = <<<'SQL'
        SELECT %1$s AS now,
            COUNT(CASE WHEN available_at IS NULL THEN 1 END) AS dead,
            COUNT(CASE WHEN attempts > 0 OR available_at <= %1$s THEN available_at END) AS pending,
            MIN(CASE WHEN available_at IS NULL THEN NULL WHEN attempts > 0 THEN first_attempt_at
                WHEN available_at <= %1$s THEN available_at END) AS oldest
        FROM background_jobs
        SQL;

    /**
     * A job is blocked from the first attempt of the one that failed, or from its own event when it came later. Only
     * the first job of a queue is tried, so each blocked job is read once for each listener that failed.
     */
    private const string BLOCKED = <<<'SQL'
        SELECT %s AS now, MIN(
            CASE WHEN failed.first_attempt_at > job.occurred_at THEN failed.first_attempt_at ELSE job.occurred_at END
        ) AS oldest
        FROM background_jobs failed JOIN background_jobs job
            ON job.aggregate = failed.aggregate AND job.domain = failed.domain AND job.position > failed.position
        WHERE failed.failures > 0
        SQL;

    public function __construct(private Source $database, private Engine $engine) {}

    public function measure(Metrics $metrics): void
    {
        foreach ($this->rows(self::COUNT) as $row) {
            $metrics->set(Metric::JobsPending, $row->integer('pending'));
            $metrics->set(Metric::OldestJobPending, self::age($row));
            $metrics->set(Metric::JobsDead, $row->integer('dead'));
        }

        foreach ($this->rows(self::BLOCKED) as $row) {
            $metrics->set(Metric::JobsBlocked, self::age($row));
        }
    }

    /** For a project that has no background work, and so no table. */
    public static function measureNothing(Metrics $metrics): void
    {
        foreach ([Metric::JobsPending, Metric::OldestJobPending, Metric::JobsDead, Metric::JobsBlocked] as $metric) {
            $metrics->set($metric, 0);
        }
    }

    /** @return list<Row> */
    private function rows(string $sql): array
    {
        return $this->database->rows(Statement::of(sprintf($sql, $this->engine->currentTime()), []));
    }

    /** @return float in seconds */
    private static function age(Row $row): float
    {
        if ($row->isEmpty('oldest')) {
            return 0;
        }

        $milliseconds = (int) $row->time('now')->format('Uv') - (int) $row->time('oldest')->format('Uv');

        return max(0, $milliseconds) / 1_000;
    }
}

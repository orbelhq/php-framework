<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement;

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

    public function __construct(private Source $database, private Engine $engine) {}

    /** @return string in the text format of Prometheus */
    public function text(): string
    {
        $count = Statement::of(sprintf(self::COUNT, $this->engine->currentTime()), []);
        $text = '';

        foreach ($this->database->rows($count) as $row) {
            $text .= self::gauge('orbel_events_pending', (string) $row->integer('pending'))
                . self::gauge('orbel_events_oldest_pending_seconds', self::age($row))
                . self::gauge('orbel_events_dead', (string) $row->integer('dead'));
        }

        return $text;
    }

    private static function gauge(string $name, string $value): string
    {
        return "# TYPE {$name} gauge\n{$name} {$value}\n";
    }

    private static function age(Row $row): string
    {
        if ($row->isEmpty('oldest')) {
            return '0';
        }

        $milliseconds = (int) $row->time('now')->format('Uv') - (int) $row->time('oldest')->format('Uv');

        return sprintf('%.3F', max(0, $milliseconds) / 1_000);
    }
}

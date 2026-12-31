<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use Orbel\Jobs\Execution\JobAction;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;

/** @internal */
final readonly class WaitingJobs
{
    /**
     * A job of one domain waits for the events that happened before to the same aggregate. Looking costs a few
     * microseconds for each job that waits so: without the names of the index, MySQL reads the whole table each time.
     */
    private const string FIRST = <<<'SQL'
        SELECT %s FROM background_jobs job WHERE action = ? AND event = ? AND available_at <= %s
            AND (aggregate IS NULL OR position = (
                SELECT earlier.position FROM background_jobs earlier
                WHERE earlier.aggregate = job.aggregate AND earlier.domain = job.domain
                ORDER BY earlier.aggregate, earlier.domain, earlier.position LIMIT 1
            )) ORDER BY available_at LIMIT 1
        SQL;

    /** @param list<JobAction> $actions */
    public function __construct(private Source $database, private Engine $engine, private array $actions) {}

    /**
     * Nothing is locked, so a worker that has nothing to do disturbs nobody.
     *
     * @return list<JobAction> the ones that have a job to do now
     */
    public function ready(): array
    {
        if ($this->actions === []) {
            return [];
        }

        $now = $this->engine->currentTime();
        [$parts, $values] = [[], []];

        foreach ($this->actions as $rank => $action) {
            $first = self::first("{$rank} AS declared", $now);
            $parts[] = "SELECT * FROM ({$first}) ready_{$rank}";
            array_push($values, $action->declared->name, $action->declared->event);
        }

        $rows = $this->database->rows(Statement::of(implode("\nUNION ALL\n", $parts), $values));
        $ranks = array_map(static fn(Row $row): int => $row->integer('declared'), $rows);

        return array_values(array_intersect_key($this->actions, array_flip($ranks)));
    }

    /** @return string the first job of an action, that takes its name and the one of its event */
    public static function first(string $columns, string $now): string
    {
        return sprintf(self::FIRST, $columns, $now);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;

/**
 * Shows the queue without changing it.
 *
 * @internal
 */
final readonly class StoredJobs
{
    private const string GROUPS = <<<'SQL'
        SELECT action, event,
            COUNT(CASE WHEN attempts > 0 OR available_at <= %1$s THEN available_at END) AS waiting,
            COUNT(CASE WHEN attempts = 0 AND available_at > %1$s THEN 1 END) AS planned,
            COUNT(CASE WHEN available_at IS NULL THEN 1 END) AS set_aside
        FROM background_jobs GROUP BY action, event ORDER BY action, event
        SQL;

    private const string JOBS = 'SELECT id, action, event, payload, aggregate, attempts, failures, available_at '
        . 'FROM background_jobs WHERE ';

    public function __construct(private Source $database, private Engine $engine) {}

    /** @return list<JobGroup> */
    public function groups(): array
    {
        $rows = $this->rows(Statement::of(sprintf(self::GROUPS, $this->engine->currentTime()), []));

        return array_map(static fn(Row $row): JobGroup => new JobGroup(
            $row->text('action'),
            $row->text('event'),
            $row->integer('waiting'),
            $row->integer('planned'),
            $row->integer('set_aside'),
        ), $rows);
    }

    /** @return list<StoredJob> the oldest of the ones that failed, or that are set aside */
    public function blocked(JobGroup $group, int $most): array
    {
        $now = $this->engine->currentTime();
        $condition = 'action = ? AND event = ? AND (available_at IS NULL OR (attempts > 0 AND '
            . "(unfinished_attempts = 0 OR available_at <= {$now}))) ORDER BY id LIMIT ?";

        return $this->jobs($condition, $group->action, $group->event, $most);
    }

    public function find(string $id): ?StoredJob
    {
        return array_first($this->jobs('id = ?', $id));
    }

    /** @return list<StoredJob> the oldest first */
    public function of(JobGroup $group, int $most): array
    {
        return $this->jobs('action = ? AND event = ? ORDER BY id LIMIT ?', $group->action, $group->event, $most);
    }

    /** @return list<StoredJob> the ones that follow this identifier */
    public function after(string $id, int $most): array
    {
        return $this->jobs('id > ? ORDER BY id LIMIT ?', $id, $most);
    }

    /** @return list<StoredJob> */
    private function jobs(string $condition, int|string ...$values): array
    {
        $statement = Statement::of(self::JOBS . $condition, array_values($values));

        return array_map(StoredJob::of(...), $this->rows($statement));
    }

    /** @return list<Row> none in a project where nobody has ever listened: it does not have the table */
    private function rows(Statement $statement): array
    {
        try {
            return $this->database->rows($statement);
        } catch (DatabaseError $error) {
            return $error->failure === Failure::MissingTable ? [] : throw $error;
        }
    }
}

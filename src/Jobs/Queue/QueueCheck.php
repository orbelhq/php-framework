<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use LogicException;
use Orbel\Jobs\Events\UnreadableEvent;
use Orbel\Jobs\Schedule;

/**
 * Refuses a new version of the program that would forget a job of the previous one (F25).
 *
 * @internal
 */
final readonly class QueueCheck
{
    /** A job can hold 64 KB. */
    private const int JOBS_AT_ONCE = 500;

    public function __construct(private StoredJobs $jobs, private KnownJobs $known) {}

    public function refuseLostJob(): void
    {
        $groups = $this->jobs->groups();

        foreach ($groups as $group) {
            if (!$this->known->has($group->action, $group->event)) {
                $this->refuse($group);
            }
        }

        if ($groups !== []) {
            $this->refuseUnreadableJob();
        }
    }

    private function refuse(JobGroup $group): void
    {
        foreach ($this->jobs->of($group, 1) as $job) {
            throw new LogicException(
                "{$job->action} " . self::whatIsLost($job) . " any more, and its job {$job->id} is not done. "
                . self::adviceFor($job),
            );
        }
    }

    private static function whatIsLost(StoredJob $job): string
    {
        return in_array($job->event, [Schedule::TIME, Schedule::ITEM], true)
            ? 'does not have this schedule'
            : "does not listen to {$job->event}";
    }

    private function refuseUnreadableJob(): void
    {
        $id = '';

        do {
            $jobs = $this->jobs->after($id, self::JOBS_AT_ONCE);
            array_walk($jobs, $this->read(...));
            $id = array_last($jobs)->id ?? '';
        } while (count($jobs) === self::JOBS_AT_ONCE);
    }

    private function read(StoredJob $job): void
    {
        try {
            $this->known->refuseUnreadable($job);
        } catch (UnreadableEvent $error) {
            throw new LogicException(
                "{$job->action} cannot read its job {$job->id} any more: {$error->getMessage()} "
                . self::adviceFor($job),
                previous: $error,
            );
        }
    }

    private static function adviceFor(StoredJob $job): string
    {
        return 'Keep the previous version until its worker did the job: when the word jobs shows it set aside, '
            . "write jobs retry {$job->id} there first. Or give it up with: jobs discard {$job->id} (F25).";
    }
}

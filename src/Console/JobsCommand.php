<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Orbel\Jobs\Queue\JobDecisions;
use Orbel\Jobs\Queue\JobGroup;
use Orbel\Jobs\Queue\KnownJobs;
use Orbel\Jobs\Queue\StoredJob;
use Orbel\Jobs\Queue\StoredJobs;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\RequestedRuns;
use Override;

/** @internal */
final readonly class JobsCommand implements Command
{
    private const int MOST_SHOWN = 100;

    private const string UNKNOWN = 'Nobody does it in this version (F20)';

    public function __construct(
        private StoredJobs $jobs,
        private KnownJobs $known,
        private JobDecisions $decisions,
        private RequestedRuns $runs,
    ) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        match ([$words[0] ?? '', count($words)]) {
            ['', 0] => $this->show($say),
            ['retry', 2] => $say($this->retry($words[1] ?? '')),
            ['discard', 2] => $say($this->discard($words[1] ?? '')),
            ['run', 2] => $say($this->start($words[1] ?? '')),
            default => throw new InvalidArgumentException(
                'Write jobs, jobs retry <id>, jobs retry --all, jobs discard <id>, or jobs run <Action> (F11).',
            ),
        };
    }

    private function retry(string $id): string
    {
        if ($id === '--all') {
            $groups = array_filter($this->jobs->groups(), $this->isKnown(...));

            return 'Jobs tried again: ' . array_sum(array_map($this->decisions->retryAll(...), $groups));
        }

        $job = $this->job($id);

        if (!$this->isKnown($job)) {
            throw new InvalidArgumentException("The job {$id} is " . self::nameOf($job) . '. ' . self::UNKNOWN);
        }

        return $this->decisions->retry($id) ? "The job {$id} is tried again." : throw new InvalidArgumentException(
            "The job {$id} has not failed, or a worker does it now (F24).",
        );
    }

    private function discard(string $id): string
    {
        $job = $this->job($id);

        return $this->decisions->discard($job->id) ? "The job {$id} is given up." : throw new InvalidArgumentException(
            "A worker does the job {$id} now. Look at it again in a moment (F11).",
        );
    }

    private function start(string $action): string
    {
        $count = $this->runs->start($action);

        return $count > 0
            ? "Jobs of {$action} that no longer wait for their time: {$count}"
            : "No job of {$action} waits for its time. The word jobs shows the others (F11).";
    }

    private function job(string $id): StoredJob
    {
        return $this->jobs->find($id) ?? throw new InvalidArgumentException(
            "There is no job \"{$id}\". The word jobs shows the ones that need you (F11).",
        );
    }

    /** @param Closure(string): void $say */
    private function show(Closure $say): void
    {
        $groups = $this->jobs->groups();

        if ($groups === []) {
            $say('No job waits.');
        }

        foreach ($groups as $group) {
            $counts = "{$group->waiting} waiting, {$group->planned} planned, {$group->setAside} set aside";
            $advice = $this->isKnown($group) ? '' : '. ' . self::UNKNOWN;
            $say(self::nameOf($group) . ": {$counts}{$advice}");
            $this->showThoseThatNeedSomeone($group, $say);
        }
    }

    /** @param Closure(string): void $say */
    private function showThoseThatNeedSomeone(JobGroup $group, Closure $say): void
    {
        $jobs = $this->isKnown($group)
            ? $this->jobs->blocked($group, self::MOST_SHOWN + 1)
            : $this->jobs->of($group, self::MOST_SHOWN + 1);

        foreach (array_slice($jobs, 0, self::MOST_SHOWN) as $job) {
            $aggregate = $job->aggregate === '' ? '' : "{$job->aggregate}, ";
            $say("  {$job->id}: {$aggregate}{$job->state}");
        }

        if (count($jobs) > self::MOST_SHOWN) {
            $say('  and others');
        }
    }

    private static function nameOf(JobGroup|StoredJob $jobs): string
    {
        return $jobs->action . match ($jobs->event) {
            Schedule::TIME => ' at its time',
            Schedule::ITEM => ' for each item',
            default => " after {$jobs->event}",
        };
    }

    private function isKnown(JobGroup|StoredJob $jobs): bool
    {
        return $this->known->has($jobs->action, $jobs->event);
    }
}

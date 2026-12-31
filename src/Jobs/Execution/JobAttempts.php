<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use Orbel\Files\ActionFiles;
use Orbel\Jobs\Queue\JobQueue;
use Orbel\Jobs\Queue\LateJobs;
use Orbel\Observability\Log;
use Orbel\Observability\Tracing\Tracer;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Tries a job once, and says what comes next.
 *
 * @internal
 */
final readonly class JobAttempts
{
    private const int MOST_UNFINISHED_ATTEMPTS = 3;

    public function __construct(
        private JobRunner $runner,
        private ActionFiles $files,
        private JobQueue $queue,
        private LateJobs $lateJobs,
        private Tracer $tracer,
        private ClockInterface $clock,
    ) {}

    public function run(JobAction $action, Job $job): JobResult
    {
        $trace = JobTrace::begin($this->tracer, $action->declared, $job);

        try {
            $result = Log::withContext($trace->fields(), fn(): JobResult => $this->attempt($action, $job));
        } catch (Throwable $error) {
            $trace->end($error);

            throw $error;
        }

        $trace->end($result->error);

        return $result;
    }

    private function attempt(JobAction $action, Job $job): JobResult
    {
        $log = new JobLog($job->attempt);

        try {
            if ($this->lateJobs->has($action->declared, $job)) {
                $this->lateJobs->discard($job);
            } elseif ($this->runs($action, $job)) {
                $log->done();
            }

            return new JobResult($action->declared->name, null);
        } catch (Throwable $error) {
            $next = RetryPolicy::of($job, $error, $this->clock->now())
                ->within($this->lateJobs->millisecondsLeft($action->declared, $job));
            $log->notDone($error, $next);
            $this->queue->giveBack($job, $next);

            return new JobResult($action->declared->name, $error);
        }
    }

    /** @return bool false when another worker took this job in the meantime */
    private function runs(JobAction $action, Job $job): bool
    {
        self::refuseADeadlyJob($job);

        return $this->files->during(
            $action->declared->action,
            [],
            fn(): bool => $this->runner->run($action, $job),
        );
    }

    private static function refuseADeadlyJob(Job $job): void
    {
        if ($job->attempt->unfinished > self::MOST_UNFINISHED_ATTEMPTS) {
            throw new DeadlyJob('The worker died, or lost its database, each time that it did this job.');
        }
    }
}

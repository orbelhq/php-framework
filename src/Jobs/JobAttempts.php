<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Orbel\Files\ActionFiles;
use Orbel\Observability\Log;
use Orbel\Observability\Tracer;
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
            self::refuseADeadlyJob($job);

            $isMine = $this->files->during(
                $action->declared->action,
                [],
                fn(): bool => $this->runner->run($action, $job),
            );

            if ($isMine) {
                $log->done();
            }

            return new JobResult($action->declared->name, null);
        } catch (Throwable $error) {
            $next = RetryPolicy::of($job, $error, $this->clock->now());
            $log->notDone($error, $next);
            $this->queue->giveBack($job, $next);

            return new JobResult($action->declared->name, $error);
        }
    }

    private static function refuseADeadlyJob(Job $job): void
    {
        if ($job->attempt->unfinished > self::MOST_UNFINISHED_ATTEMPTS) {
            throw new DeadlyJob('The worker died, or lost its database, each time that it did this job.');
        }
    }
}

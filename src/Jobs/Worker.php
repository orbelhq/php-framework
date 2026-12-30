<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseError;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Does the jobs that wait, one after the other.
 *
 * @internal
 */
final readonly class Worker
{
    private const int MOST_UNFINISHED_ATTEMPTS = 3;

    private const int SHORTEST_PAUSE_IN_MICROSECONDS = 100_000;

    private const int LONGEST_PAUSE_IN_MICROSECONDS = 2_000_000;

    /** A look at a long queue costs more, so it comes less often. */
    private const int PAUSES_FOR_ONE_LOOK = 10;

    private const int PAUSE_AFTER_AN_OUTAGE_IN_MICROSECONDS = 1_000_000;

    private Turns $turns;

    /** @param list<ListeningAction> $actions */
    public function __construct(
        private WaitingJobs $waiting,
        private JobQueue $queue,
        private JobRunner $runner,
        private WorkerSignals $signals,
        private ClockInterface $clock,
        private array $actions,
    ) {
        $this->turns = new Turns();
    }

    /** It ends when the system asks. */
    public function run(): void
    {
        $this->signals->listen();
        Log::info('sys_startup', 'The worker is ready');

        while (!$this->signals->isStopping) {
            $this->signals->pause($this->pauseAfterWork());
        }

        Log::info('sys_shutdown', 'The worker stops');
    }

    /** @return int in microseconds */
    private function pauseAfterWork(): int
    {
        $start = hrtime(true);

        try {
            return $this->workOnce() ? 0 : min(
                self::LONGEST_PAUSE_IN_MICROSECONDS,
                self::SHORTEST_PAUSE_IN_MICROSECONDS
                    + intdiv(hrtime(true) - $start, 1_000) * self::PAUSES_FOR_ONE_LOOK,
            );
        } catch (DatabaseError $error) {
            Log::exception($error);

            return self::PAUSE_AFTER_AN_OUTAGE_IN_MICROSECONDS;
        }
    }

    /** @return bool whether there was a job to do */
    public function workOnce(): bool
    {
        foreach ($this->turns->order($this->waiting->ready($this->actions)) as $action) {
            $job = $this->queue->take($action->listener);

            if ($job !== null) {
                $this->turns->serve($action);
                $context = JobLog::context($action->listener, $job);
                Log::withContext($context, fn() => $this->attempt($action, $job));

                return true;
            }
        }

        return false;
    }

    private function attempt(ListeningAction $action, Job $job): void
    {
        $log = new JobLog();

        try {
            self::refuseADeadlyJob($job);

            if ($this->runner->run($action, $job)) {
                $log->done();
            }
        } catch (Throwable $error) {
            $next = RetryPolicy::of($job, $error, $this->clock->now());
            $log->notDone($error, $next);
            $this->queue->giveBack($job, $next);
        }
    }

    private static function refuseADeadlyJob(Job $job): void
    {
        if ($job->attempt->unfinished > self::MOST_UNFINISHED_ATTEMPTS) {
            throw new DeadlyJob('The worker died, or lost its database, each time that it did this job.');
        }
    }
}

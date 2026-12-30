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

    /** More than a database that does not answer can keep it. */
    private const int MILLISECONDS_WITHOUT_A_JOB = 60_000;

    private const int MILLISECONDS_TO_STOP = 5_000;

    private Turns $turns;

    public function __construct(
        private TimedWork $timedWork,
        private WaitingJobs $waiting,
        private JobQueue $queue,
        private JobRunner $runner,
        private WorkerSignals $signals,
        private PlaceShare $share,
        private ClockInterface $clock,
    ) {
        $this->turns = new Turns();
    }

    /** It ends when the system asks. */
    public function run(Heartbeat $heartbeat): void
    {
        $this->signals->listen();

        while (!$this->signals->isStopping && $heartbeat->isHeard()) {
            $this->signals->pause($this->pauseAfterWork($heartbeat));
        }
    }

    /** @return int in microseconds */
    private function pauseAfterWork(Heartbeat $heartbeat): int
    {
        $start = hrtime(true);

        try {
            return $this->workOnce($heartbeat) !== null ? 0 : min(
                self::LONGEST_PAUSE_IN_MICROSECONDS,
                self::SHORTEST_PAUSE_IN_MICROSECONDS
                    + intdiv(hrtime(true) - $start, 1_000) * self::PAUSES_FOR_ONE_LOOK,
            );
        } catch (DatabaseError $error) {
            Log::exception($error);

            return self::PAUSE_AFTER_AN_OUTAGE_IN_MICROSECONDS;
        }
    }

    /** @return ?JobResult null when nothing waits */
    public function workOnce(Heartbeat $heartbeat): ?JobResult
    {
        $heartbeat->promise(self::MILLISECONDS_WITHOUT_A_JOB);
        $this->timedWork->runWhenDue();

        foreach ($this->turns->order($this->waiting->ready()) as $action) {
            $work = fn(): ?JobResult => $this->workFor($action, $heartbeat);
            $result = $this->share->during($action->declared, $work);

            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    private function workFor(JobAction $action, Heartbeat $heartbeat): ?JobResult
    {
        $job = $this->queue->take($action->declared);

        if ($job === null) {
            return null;
        }

        $this->turns->serve($action);
        $heartbeat->promise(self::longestSilence($action->declared));

        return Log::withContext(
            JobLog::context($action->declared, $job),
            fn(): JobResult => $this->attempt($action, $job),
        );
    }

    /** After the reservation the job belongs to everyone, but a short one has the time to stop by itself. */
    private static function longestSilence(DeclaredJob $declared): int
    {
        return max(
            JobQueue::reservedMilliseconds($declared),
            $declared->timeoutSeconds * 1_000 + self::MILLISECONDS_TO_STOP,
        );
    }

    private function attempt(JobAction $action, Job $job): JobResult
    {
        $log = new JobLog($job->attempt);

        try {
            self::refuseADeadlyJob($job);

            if ($this->runner->run($action, $job)) {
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

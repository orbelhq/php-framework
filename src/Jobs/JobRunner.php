<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Orbel\Application\Caller;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\JobCalls;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\Transaction;
use Psr\Clock\ClockInterface;

/**
 * Runs an action for one job, with the limits that the project declares.
 *
 * @internal
 */
final readonly class JobRunner
{
    public function __construct(
        private Transaction $transaction,
        private ReadSide $reads,
        private JobQueue $queue,
        private CallTime $callTime,
        private JobCalls $jobCalls,
        private WorkerSignals $signals,
        private ClockInterface $clock,
    ) {}

    /** @return bool false when another worker took this job in the meantime */
    public function run(JobAction $action, Job $job): bool
    {
        $inTime = fn(): bool => $action->declared->isInTransaction
            ? $this->once($action, $job)
            : $this->alone($action, $job);

        try {
            return $this->signals->within(
                $action->declared->timeoutSeconds,
                fn(): bool => $this->reads->withStatementLimit($action->declared->statementSeconds, $inTime),
            );
        } catch (JobInterrupted|JobTimedOut $interruption) {
            // The action was perhaps in the middle of a transaction or of a read.
            $this->transaction->abandon();
            $this->reads->close();

            throw $interruption;
        }
    }

    /** The job goes away first: a worker that slept too long finds nothing, and changes nothing (F6). */
    private function once(JobAction $action, Job $job): bool
    {
        return $this->transaction->run(function () use ($action, $job): bool {
            $isMine = $this->queue->remove($job);

            if ($isMine) {
                $this->work($action, $job);
            }

            return $isMine;
        }, $action->declared->isolation);
    }

    /** The action can run twice, when the worker dies before the end (F7). */
    private function alone(JobAction $action, Job $job): bool
    {
        $this->work($action, $job);

        return $this->transaction->run(fn(): bool => $this->queue->remove($job));
    }

    private function work(JobAction $action, Job $job): void
    {
        $caller = Caller::system($this->clock->now());
        $run = static fn() => $action->run($caller, $job->payload);

        $this->jobCalls->during($job->id, fn() => $this->callTime->during(
            $action->declared->timeoutSeconds,
            null,
            fn() => $this->signals->interruptible($run),
        ));
    }
}

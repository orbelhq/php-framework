<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use Orbel\Jobs\Queue\JobQueue;
use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Transaction\Transaction;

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
        private JobExecution $execution,
        private WorkerSignals $signals,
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
                $this->execution->run($action, $job);
            }

            return $isMine;
        }, $action->declared->isolation);
    }

    /** The action can run twice, when the worker dies before the end (F7). */
    private function alone(JobAction $action, Job $job): bool
    {
        $this->execution->run($action, $job);

        return $this->transaction->run(fn(): bool => $this->queue->remove($job));
    }
}

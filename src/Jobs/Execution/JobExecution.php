<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceChoices;
use Orbel\Jobs\Queue\JobQueue;
use Psr\Clock\ClockInterface;

/**
 * Runs the action of a job, whose calls to other services are recognized from one try to the next.
 *
 * @internal
 */
final readonly class JobExecution
{
    public function __construct(
        private CallTime $callTime,
        private JobCalls $jobCalls,
        private ServiceChoices $choices,
        private JobQueue $queue,
        private WorkerSignals $signals,
        private ClockInterface $clock,
    ) {}

    public function run(JobAction $action, Job $job): void
    {
        $caller = Caller::system($this->clock->now());
        $run = static fn() => $action->run($caller, $job->payload);
        $timed = fn() => $this->callTime->during(
            $action->declared->timeoutSeconds,
            null,
            fn() => $this->signals->interruptible($run),
        );
        $this->jobCalls->during(
            $job->id,
            $action->declared->isInTransaction ? $timed : fn() => $this->withEarlierChoices($job, $timed),
        );
    }

    /** @param Closure(): mixed $work */
    private function withEarlierChoices(Job $job, Closure $work): void
    {
        $this->choices->during(
            $job->services,
            fn(array $services) => $this->queue->noteServices($job, $services),
            $work,
        );
    }
}

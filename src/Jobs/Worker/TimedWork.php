<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Orbel\Jobs\Scheduling\Scheduler;
use Psr\Clock\ClockInterface;

/**
 * What a worker does because its time comes, before it looks for a job.
 *
 * @internal
 */
final readonly class TimedWork
{
    public function __construct(
        private Scheduler $scheduler,
        private Cleaning $cleaning,
        private ClockInterface $clock,
    ) {}

    public function runWhenDue(): void
    {
        $this->scheduler->queueDue($this->clock->now());
        $this->cleaning->runWhenDue();
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Execution\Job;
use Orbel\Observability\Log;
use Orbel\Persistence\Transaction\Transaction;
use Psr\Clock\ClockInterface;

/**
 * Discards the messages that come too late to be useful.
 *
 * @internal
 */
final readonly class LateJobs
{
    public function __construct(
        private Transaction $transaction,
        private JobQueue $queue,
        private ClockInterface $clock,
    ) {}

    public function has(DeclaredJob $declared, Job $job): bool
    {
        return $this->millisecondsLeft($declared, $job) === 0;
    }

    /** @return ?int `null` for a job that is always useful */
    public function millisecondsLeft(DeclaredJob $declared, Job $job): ?int
    {
        $age = (int) $this->clock->now()->format('Uv') - (int) $job->occurredAt->format('Uv');

        return $declared->usefulSeconds === null ? null : max(0, $declared->usefulSeconds * 1_000 - $age);
    }

    public function discard(Job $job): void
    {
        if ($this->transaction->run(fn(): bool => $this->queue->remove($job))) {
            Log::info('notification.expired', 'A message was too late to be useful');
        }
    }
}

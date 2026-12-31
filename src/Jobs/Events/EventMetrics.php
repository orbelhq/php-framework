<?php

declare(strict_types=1);

namespace Orbel\Jobs\Events;

use Orbel\Domain\ShortName;
use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Transaction\Transaction;

/**
 * Counts each event of the business by its name, so that a project writes no counter (O21).
 *
 * @internal
 */
final readonly class EventMetrics
{
    public function __construct(private Metrics $metrics) {}

    /**
     * Shows zero for each event, before its first time (O18).
     *
     * @param list<string> $names
     */
    public function announce(array $names): void
    {
        foreach ($names as $name) {
            $this->metrics->add(Metric::Events, [$name], 0);
        }
    }

    /** @param list<object> $events */
    public function countOnceStored(array $events, Transaction $transaction): void
    {
        $transaction->afterCommit(function () use ($events): void {
            foreach ($events as $event) {
                $this->metrics->add(Metric::Events, [ShortName::of($event::class)]);
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

use Orbel\Domain\AggregateRoot;
use Orbel\Persistence\Transaction\Transaction;
use ReflectionProperty;

/**
 * Sends each event that an aggregate recorded, once.
 *
 * @internal
 */
final readonly class RecordedEvents
{
    private ReflectionProperty $events;

    public function __construct(private Transaction $transaction, private Outbox $outbox)
    {
        $this->events = new ReflectionProperty(AggregateRoot::class, 'events');
    }

    /** @param string $name of the aggregate, among all the ones of the database */
    public function send(string $name, AggregateRoot $aggregate): void
    {
        $events = $aggregate->recordedEvents();

        if ($events === []) {
            return;
        }

        $this->outbox->add($name, $events);
        $this->events->setValue($aggregate, []);
        $this->transaction->onRollback(fn() => $this->events->setValue($aggregate, $events));
    }
}

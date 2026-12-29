<?php

declare(strict_types=1);

namespace Orbel\Domain;

/** What is loaded, changed and stored as one, such as an order with its lines. */
abstract class AggregateRoot
{
    /** @var list<object> */
    private array $events = [];

    private int $version = 0;

    /** 0 until it is stored, then one more at each change. */
    final public function version(): int
    {
        return $this->version;
    }

    final protected function record(object $event): void
    {
        $this->events[] = $event;
    }

    /**
     * A method, because a public property would take the name of a field from the aggregates of a project.
     *
     * @return list<object>
     */
    final public function recordedEvents(): array
    {
        return $this->events;
    }
}

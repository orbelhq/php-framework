<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

abstract class Entity
{
    /** @var list<object> */
    private array $events = [];

    final protected function record(object $event): void
    {
        $this->events[] = $event;
    }

    /**
     * A method, because a public property would take the name of a field from the entities of a project.
     *
     * @return list<object>
     */
    final public function recordedEvents(): array
    {
        return $this->events;
    }
}

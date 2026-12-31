<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

/**
 * Keeps the events of an action in its own transaction, so that none is lost.
 *
 * @link https://microservices.io/patterns/data/transactional-outbox
 * @internal
 */
interface Outbox
{
    /**
     * @param string $aggregate its table and its identifier: the events of one aggregate keep their order
     * @param non-empty-list<object> $events
     */
    public function add(string $aggregate, array $events): void;
}

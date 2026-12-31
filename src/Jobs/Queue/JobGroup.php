<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

/**
 * How many jobs an action has after one event.
 *
 * @internal
 */
final readonly class JobGroup
{
    /**
     * @param int $waiting due, or tried already
     * @param int $planned due later
     */
    public function __construct(
        public string $action,
        public string $event,
        public int $waiting,
        public int $planned,
        public int $setAside,
    ) {}
}

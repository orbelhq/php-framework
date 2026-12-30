<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Closure;
use Orbel\Application\Caller;
use Orbel\Routing\ActionMethod;

/**
 * An action that is ready to receive the events that it listens to.
 *
 * @internal
 */
final readonly class ListeningAction
{
    /** @param Closure(mixed...): mixed $action */
    private function __construct(public Listen $listener, private EventReader $event, private Closure $action) {}

    /** @param Closure(class-string): object $build gives the action */
    public static function of(Listen $listener, Closure $build): self
    {
        $method = ActionMethod::of($listener->action, 'run');

        return new self($listener, EventReader::of($method), $method->on($build($listener->action)));
    }

    public function run(Caller $caller, string $payload): void
    {
        ($this->action)($caller, ...$this->event->read($payload));
    }
}

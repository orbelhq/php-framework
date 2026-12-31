<?php

declare(strict_types=1);

namespace Orbel\Jobs\Events;

use LogicException;
use Orbel\Domain\ShortName;
use Orbel\Jobs\Listen;

/** @internal */
final readonly class Listeners
{
    /** @param array<class-string, list<Listen>> $byEvent */
    private function __construct(public array $byEvent) {}

    /**
     * @param list<Listen> $listeners
     * @param list<class-string> $events all the ones of the project
     * @param list<class-string> $eventsOfTheCore a project listens to them only when it wants
     */
    public static function of(array $listeners, array $events, array $eventsOfTheCore = []): self
    {
        $classes = self::byName([...$events, ...$eventsOfTheCore]);
        self::refuseTheSameName($listeners);
        $byEvent = array_fill_keys(array_values($classes), []);

        foreach ($listeners as $listener) {
            $event = $classes[$listener->event] ?? throw new LogicException(
                "{$listener->action} listens to {$listener->event}, that no domain has in Domain/Events (F3).",
            );
            ListenedFields::refuseUnknown($listener->actionMethod(), $event);
            $byEvent[$event][] = $listener;
        }

        foreach (array_diff(array_keys($byEvent, [], true), $eventsOfTheCore) as $event) {
            throw new LogicException("Nobody listens to {$event}. Write a listener, or delete the event (V10).");
        }

        return new self($byEvent);
    }

    /** @return list<Listen> */
    public function all(): array
    {
        return array_merge(...array_values($this->byEvent));
    }

    /** @return list<string> the names of the events of the project */
    public function events(): array
    {
        return array_map(ShortName::of(...), array_keys($this->byEvent));
    }

    /** @return list<Listen> */
    public function to(object $event): array
    {
        return $this->byEvent[$event::class] ?? throw new LogicException(
            $event::class . ' is not in the folder Domain/Events of a domain, so nobody can listen to it (V1).',
        );
    }

    /**
     * @param list<class-string> $events
     * @return array<string, class-string>
     */
    private static function byName(array $events): array
    {
        $classes = [];

        foreach ($events as $event) {
            $name = ShortName::of($event);

            if (isset($classes[$name])) {
                throw new LogicException("{$classes[$name]} and {$event} have the same name. Rename one (V2).");
            }

            $classes[$name] = $event;
        }

        return $classes;
    }

    /**
     * An action can listen to several events, once to each.
     *
     * @param list<Listen> $listeners
     */
    private static function refuseTheSameName(array $listeners): void
    {
        $actions = [];
        $pairs = [];

        foreach ($listeners as $listener) {
            $pair = "{$listener->event} {$listener->name}";
            $other = $actions[$listener->name] ??= $listener->action;

            if ($other !== $listener->action) {
                throw new LogicException("{$other} and {$listener->action} have the same name. Rename one (F32).");
            }

            if (isset($pairs[$pair])) {
                throw new LogicException("{$listener->action} listens twice to {$listener->event}. Keep one (F32).");
            }

            $pairs[$pair] = true;
        }
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Orbel\Routing\ActionMethod;

/**
 * The jobs that this version of the program can do.
 *
 * @internal
 */
final readonly class KnownJobs
{
    /** @param array<string, EventReader> $readers by action and event */
    private function __construct(private array $readers) {}

    /** @param list<Listen> $listeners */
    public static function of(array $listeners): self
    {
        $readers = [];

        foreach ($listeners as $listener) {
            $method = ActionMethod::of($listener->action, 'run');
            $readers[self::key($listener->name, $listener->event)] = EventReader::of($method);
        }

        return new self($readers);
    }

    public function has(string $action, string $event): bool
    {
        return isset($this->readers[self::key($action, $event)]);
    }

    /** @throws UnreadableEvent */
    public function refuseUnreadable(StoredJob $job): void
    {
        ($this->readers[self::key($job->action, $job->event)] ?? null)?->read($job->payload);
    }

    private static function key(string $action, string $event): string
    {
        return "{$action} {$event}";
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Jobs\Queue;

use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Events\EventReader;
use Orbel\Jobs\Events\UnreadableEvent;

/**
 * The jobs that this version of the program can do.
 *
 * @internal
 */
final readonly class KnownJobs
{
    /** @param array<string, EventReader> $readers by action and event */
    private function __construct(private array $readers) {}

    /** @param list<DeclaredJob> $jobs */
    public static function of(array $jobs): self
    {
        $readers = [];

        foreach ($jobs as $job) {
            $readers[self::key($job->name, $job->event)] = EventReader::of($job->actionMethod());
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

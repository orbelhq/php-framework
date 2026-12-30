<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use DateTimeImmutable;
use Orbel\Persistence\Row;

/**
 * What one listener has to do for one event.
 *
 * @internal
 */
final readonly class Job
{
    private function __construct(
        public string $id,
        public string $event,
        public string $payload,
        public string $trace,
        public Attempt $attempt,
    ) {}

    /** @param Row $row as it was before this attempt */
    public static function taken(Row $row, DateTimeImmutable $now): self
    {
        return new self(
            $row->text('id'),
            $row->text('event'),
            $row->text('payload'),
            $row->text('trace'),
            Attempt::after($row, $now),
        );
    }
}

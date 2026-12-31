<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use DateTimeImmutable;

/**
 * The times when a schedule comes back.
 *
 * @internal
 */
interface Recurrence
{
    /** As `scheduled_tasks` keeps it: when it changes, the next time is counted again. */
    public string $text { get; }

    /** @var array<string, string> `every`, or `cron` and `timeZone` */
    public array $written { get; }

    public function lastUntil(DateTimeImmutable $now): DateTimeImmutable;

    public function nextAfter(DateTimeImmutable $now): DateTimeImmutable;
}

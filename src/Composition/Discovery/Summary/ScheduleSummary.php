<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Jobs\Schedule;

/** @internal */
final readonly class ScheduleSummary
{
    /**
     * @param ?string $domain null when the project does not hold the action
     * @param class-string $action
     * @param array<string, string> $when `every`, or `cron` and `timeZone`
     */
    private function __construct(public ?string $domain, public string $action, public array $when) {}

    public static function of(Schedule $schedule, ProjectFolder $project): self
    {
        return new self($project->domainOf($schedule->action), $schedule->action, $schedule->recurrence->written);
    }
}

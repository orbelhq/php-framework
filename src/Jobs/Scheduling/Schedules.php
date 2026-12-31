<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use DateTimeImmutable;
use LogicException;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Events\ListenedFields;
use Orbel\Jobs\Events\Listeners;
use Orbel\Jobs\Schedule;

/** @internal */
final readonly class Schedules
{
    /** @param list<Schedule> $all */
    private function __construct(public array $all) {}

    /** @param list<Schedule> $schedules */
    public static function of(array $schedules, Listeners $listeners): self
    {
        $actions = array_column($listeners->all(), 'action', 'name');
        $names = [];

        foreach ($schedules as $schedule) {
            $other = $actions[$schedule->name] ?? $schedule->action;

            if ($other !== $schedule->action) {
                throw new LogicException("{$other} and {$schedule->action} have the same name. Rename one (F32).");
            }

            if (isset($names[$schedule->name])) {
                throw new LogicException(
                    "{$schedule->action} has two schedules, and never runs twice at once (F14). "
                    . "Write one, such as Schedule::cron('0 3,15 * * *', …) for two hours.",
                );
            }

            $actions[$schedule->name] = $schedule->action;
            $names[$schedule->name] = true;
            self::refuseUnknownFields($schedule);
        }

        return new self($schedules);
    }

    private static function refuseUnknownFields(Schedule $schedule): void
    {
        $item = $schedule->items === null ? [] : [$schedule->items->field];
        ListenedFields::refuseOthers($schedule->actionMethod(), ['scheduledFor', ...$item], 'its schedule');
        ListenedFields::refuseOtherType($schedule->actionMethod(), 'scheduledFor', DateTimeImmutable::class);
    }

    /** @return list<DeclaredJob> what the queue can hold for them */
    public function jobs(): array
    {
        $jobs = [];

        foreach ($this->all as $schedule) {
            $jobs[] = $schedule;

            if ($schedule->items !== null) {
                $jobs[] = $schedule->listing();
            }
        }

        return $jobs;
    }
}

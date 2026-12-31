<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\ItemQuery;
use Orbel\Jobs\JobAction;
use Orbel\Jobs\ListItems;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\WaitingItems;

/**
 * Builds the actions that a worker runs.
 *
 * @internal
 */
final readonly class ProjectJobs
{
    public function __construct(private ProjectNeeds $needs, private ProjectDatabases $databases) {}

    /**
     * @param Closure(class-string): object $build
     * @return list<JobAction> a mistake in one of them stops the start
     */
    public function actions(Closure $build): array
    {
        $schedules = $this->needs->schedules->all;
        $actions = array_map(
            static fn(DeclaredJob $job): JobAction => JobAction::of($job, $build),
            [...$this->needs->listeners->all(), ...$this->needs->jobsOfTheCore(), ...$schedules],
        );

        foreach ($schedules as $schedule) {
            if ($schedule->items !== null) {
                $list = $this->list($schedule, $schedule->items, $build);
                $actions[] = JobAction::of($schedule->listing(), static fn(): ListItems => $list);
            }
        }

        return $actions;
    }

    /** @param Closure(class-string): object $build */
    private function list(Schedule $schedule, ItemQuery $items, Closure $build): ListItems
    {
        return new ListItems(
            $schedule,
            $items->field,
            $items->reader($build),
            new WaitingItems($this->databases->reads),
            $this->databases->transaction,
        );
    }
}

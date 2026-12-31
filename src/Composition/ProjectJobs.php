<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Execution\JobAction;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\ItemQuery;
use Orbel\Jobs\Scheduling\ListItems;
use Orbel\Jobs\Scheduling\WaitingItems;
use Orbel\Notifications\NotificationJobs;

/**
 * Builds the actions that a worker runs.
 *
 * @internal
 */
final readonly class ProjectJobs
{
    public function __construct(
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectNotifications $notifications,
    ) {}

    /**
     * @param Closure(class-string): object $build
     * @return list<JobAction> a mistake in one of them stops the start
     */
    public function actions(Closure $build): array
    {
        $schedules = $this->needs->schedules->all;
        $actions = array_map(
            static fn(DeclaredJob $job): JobAction => JobAction::of($job, $build),
            [...$this->needs->jobsOfTheCore(), ...$schedules],
        );

        foreach ($schedules as $schedule) {
            if ($schedule->items !== null) {
                $list = $this->list($schedule, $schedule->items, $build);
                $actions[] = JobAction::of($schedule->listing(), static fn(): ListItems => $list);
            }
        }

        return [...$this->listeners($build), ...$actions];
    }

    /**
     * @param Closure(class-string): object $build
     * @return list<JobAction>
     */
    private function listeners(Closure $build): array
    {
        $notifier = $this->notifications->notifier($build);

        return array_map(static function (Listen $listener) use ($build, $notifier): JobAction {
            $action = JobAction::of($listener, $build);

            return NotificationJobs::isOne($listener) ? $action->then($notifier->sending($listener)) : $action;
        }, $this->needs->listeners->all());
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

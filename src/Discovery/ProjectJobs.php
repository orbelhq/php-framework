<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\Config\CoreSettings;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\ItemQuery;
use Orbel\Jobs\JobAction;
use Orbel\Jobs\Listen;
use Orbel\Jobs\ListItems;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\WaitingItems;
use Orbel\Notifications\NotificationJobs;
use Orbel\Notifications\Notifier;
use Orbel\Notifications\ScreenSender;
use Orbel\Notifications\SmtpEmail;

/**
 * Builds the actions that a worker runs.
 *
 * @internal
 */
final readonly class ProjectJobs
{
    public function __construct(
        private CoreSettings $settings,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ?SmtpEmail $mailServer,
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
        $screen = $this->settings->isLocal() ? new ScreenSender() : null;
        $mailServer = $this->mailServer;
        $notifier = $mailServer === null
            ? new Notifier($this->needs->channels, $build, $screen)
            : new Notifier(
                $this->needs->channels->withMailServer(),
                static fn(string $company): object => $company === SmtpEmail::class ? $mailServer : $build($company),
                $screen,
            );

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

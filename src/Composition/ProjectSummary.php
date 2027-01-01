<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Composition\Discovery\Summary\EventSummary;
use Orbel\Composition\Discovery\Summary\ListenerSummary;
use Orbel\Composition\Discovery\Summary\RouteSummary;
use Orbel\Composition\Discovery\Summary\ScheduleSummary;
use Orbel\Config\CoreSettings;
use Orbel\Jobs\Events\Listeners;
use Orbel\Jobs\Schedule;
use Orbel\Routing\Matching\RouteTree;
use Orbel\Routing\Route;

/**
 * What the code of a project opens, limits and does alone (A2). It reads no setting, so a CI without any secret can
 * ask for it, and the same code always gives the same text (L8).
 *
 * @internal
 */
final readonly class ProjectSummary
{
    public mixed $openapi;

    /** @var list<RouteSummary> */
    public array $routes;

    /** @var list<ListenerSummary> */
    public array $listeners;

    /** @var list<ScheduleSummary> */
    public array $schedules;

    /** @var list<EventSummary> */
    public array $events;

    private function __construct(ProjectFolder $project)
    {
        $noSetting = new CoreSettings([]);
        $needs = new ProjectNeeds($noSetting, $project);
        // The tree refuses what the start would refuse, such as two routes with the same address.
        $routes = new RouteTree($needs->routes)->routes;
        $document = ProjectDocument::of($routes, $noSetting, acceptsIdempotencyKeys: false);

        $this->openapi = json_decode($document, flags: JSON_THROW_ON_ERROR);
        $this->routes = array_map(static fn(Route $one): RouteSummary => new RouteSummary($one), $routes);
        $this->listeners = self::listeners($needs->listeners, $project);
        $this->schedules = array_map(
            static fn(Schedule $one): ScheduleSummary => ScheduleSummary::of($one, $project),
            $needs->schedules->all,
        );
        $this->events = array_map(
            static fn(string $one): EventSummary => new EventSummary($one, $project),
            $project->events(),
        );
    }

    /**
     * A notification has one job for each of its channels, and is one listener here.
     *
     * @return list<ListenerSummary>
     */
    private static function listeners(Listeners $listeners, ProjectFolder $project): array
    {
        $summaries = [];

        foreach ($listeners->byEvent as $event => $all) {
            foreach (array_unique(array_column($all, 'action')) as $action) {
                $summaries[] = new ListenerSummary($project->domainOf($action), $event, $action);
            }
        }

        return $summaries;
    }

    public static function written(ProjectFolder $project): string
    {
        return json_encode(new self($project), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}

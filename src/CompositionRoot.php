<?php

declare(strict_types=1);

namespace Orbel;

use Closure;
use Orbel\Clock\SystemClock;
use Orbel\Config\CoreSettings;
use Orbel\Console\Command;
use Orbel\Console\RunAction;
use Orbel\Console\ServeCommand;
use Orbel\Console\SharedMemory;
use Orbel\Console\WorkerCommand;
use Orbel\Container\Container;
use Orbel\Discovery\ProjectCache;
use Orbel\Discovery\ProjectClasses;
use Orbel\Discovery\ProjectCleaning;
use Orbel\Discovery\ProjectCommands;
use Orbel\Discovery\ProjectDatabases;
use Orbel\Discovery\ProjectFacades;
use Orbel\Discovery\ProjectFolder;
use Orbel\Discovery\ProjectJobs;
use Orbel\Discovery\ProjectMetrics;
use Orbel\Discovery\ProjectNeeds;
use Orbel\Discovery\ProjectObjects;
use Orbel\Discovery\ProjectRequests;
use Orbel\Discovery\ProjectServers;
use Orbel\Discovery\ProjectSessions;
use Orbel\Discovery\ProjectStores;
use Orbel\Discovery\Substitutes;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Origins;
use Orbel\Http\Server\Proxies;
use Orbel\Http\Server\Server;
use Orbel\Jobs\Cleaning;
use Orbel\Jobs\PlaceShare;
use Orbel\Jobs\Worker;
use Orbel\Observability\StartStep;
use Orbel\Observability\Steps;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Security\Servers;
use Orbel\Security\Sessions;

/** @internal */
final readonly class CompositionRoot
{
    private ProjectDatabases $databases;

    private ProjectNeeds $needs;

    private ProjectMetrics $metrics;

    public ProjectServers $servers;

    private ProjectSessions $sessions;

    private ProjectStores $stores;

    private ProjectObjects $objects;

    private ProjectFacades $facades;

    private Cleaning $cleaning;

    public ProjectCommands $commands;

    private ProjectRequests $requests;

    private Substitutes $substitutes;

    public function __construct(
        private CoreSettings $settings,
        private ProjectFolder $project,
        ?Substitutes $substitutes = null,
    ) {
        $substitutes ??= Substitutes::none(new SystemClock());
        $this->substitutes = $substitutes;
        $clock = $substitutes->clock;
        $this->needs = new ProjectNeeds($settings, $project);
        $this->databases = new ProjectDatabases($settings, $project, $this->needs, $substitutes);
        $this->metrics = new ProjectMetrics($this->needs, $this->databases);
        $this->stores = new ProjectStores($settings, $this->databases->transaction, $clock);
        $this->sessions = new ProjectSessions($settings, $this->needs, $this->databases, $this->stores, $substitutes);
        $this->objects = new ProjectObjects($settings, $this->needs, $this->databases, $this->sessions, $clock);
        $this->facades = new ProjectFacades($settings, $this->needs, $this->databases, $this->stores, $substitutes);
        $this->cleaning = new ProjectCleaning($this->needs, $this->databases)->cleaning();
        $this->commands = $this->withoutRequests();
        $this->requests = $this->withRequests();
        $this->servers = new ProjectServers($settings, $this->databases, $this->requests, $this->metrics);
    }

    private function withoutRequests(): ProjectCommands
    {
        return new ProjectCommands(
            $this->project,
            $this->needs,
            $this->databases,
            $this->sessions,
            $this->cleaning,
            $this->facades,
            $this->substitutes->clock,
        );
    }

    private function withRequests(): ProjectRequests
    {
        return new ProjectRequests(
            $this->settings,
            $this->needs,
            $this->databases,
            $this->stores,
            $this->sessions,
            $this->facades->callTime,
            $this->substitutes,
        );
    }

    public static function checkSettings(CoreSettings $settings): void
    {
        $settings->check();
        Proxies::at($settings->trustedProxies());
        Origins::of($settings->allowedOrigins());
    }

    /** @return array<string, Closure(): Command> by name: only the one that is asked reads the settings */
    public static function commands(CoreSettings $settings, ProjectFolder $project): array
    {
        $root = static function () use ($settings, $project): self {
            $settings->warnAboutMisspelledNames();
            self::checkSettings($settings);

            return new self($settings, $project);
        };

        $rootWithSharedMemory = static function () use ($root): self {
            SharedMemory::open();

            return $root();
        };

        return [
            'serve' => static fn(): Command => $rootWithSharedMemory()->serveCommand(),
            'worker' => static fn(): Command => $rootWithSharedMemory()->workerCommand(),
            'migrate' => static fn(): Command => $root()->commands->migrate(),
            'backup' => static fn(): Command => $root()->commands->backup(),
            'restore' => static fn(): Command => $root()->commands->restore(),
            'jobs' => static fn(): Command => $root()->commands->jobs(),
            'feature' => static fn(): Command => $root()->commands->feature(),
            'run' => static fn(): Command => $root()->runAction(),
        ];
    }

    public function server(Steps $start): Server
    {
        return $this->servers->ofTheApi($this->app($start)->handle(...), $this->workAfterAnAnswer(...));
    }

    private function workAfterAnAnswer(): void
    {
        new Servers($this->databases->transaction)->refresh();
        $this->cleaning->runAfterAnAnswer();
    }

    public function app(Steps $start): App
    {
        $mappings = ProjectClasses::mappingsOf($this->project);
        $start->enter(StartStep::Assembly);
        $this->facades->start();
        $build = $this->container($mappings)->get(...);
        new ProjectJobs($this->needs, $this->databases)->actions($build);

        return $this->requests->app($build, $start);
    }

    /** A mistake of the project is seen now: the server would show it at each request. */
    private function serveCommand(): ServeCommand
    {
        $this->server(Steps::ofAStart());

        return new ServeCommand(
            $this->settings,
            $this->databases->databaseCheck(),
            "{$this->project->root}/public",
            $this->sessions->chosenStore,
            $this->workerCommand(...),
        );
    }

    private function workerCommand(): WorkerCommand
    {
        $health = $this->servers->healthOfTheWorker();

        return $this->commands->worker($this->actions(), $health, $this->settings->memoryLimit());
    }

    public function runAction(): RunAction
    {
        return $this->commands->run($this->actions());
    }

    /** A worker in the process that asks for it. */
    public function worker(PlaceShare $share): Worker
    {
        $actions = new ProjectJobs($this->needs, $this->databases)->actions($this->actions());

        return $this->commands->workerOf($actions, $share);
    }

    /** @return Closure(class-string): object gives the actions of a program that answers no request */
    private function actions(): Closure
    {
        $this->facades->start();

        return $this->container(ProjectClasses::mappingsOf($this->project))->get(...);
    }

    private function container(Mappings $mappings): Container
    {
        $objects = [...$this->objects->by($mappings), ...$this->substitutes->objects];
        $build = new Container($this->project, $objects)->get(...);
        $cache = new ProjectCache(
            $this->settings->stores,
            $this->project,
            $this->databases,
            $this->stores,
            $this->substitutes,
        );

        return new Container(
            $this->project,
            [...$objects, ...$cache->objects($build)],
            [Sessions::class => $this->sessions->sessionsFor(...)],
        );
    }
}

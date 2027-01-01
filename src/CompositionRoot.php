<?php

declare(strict_types=1);

namespace Orbel;

use Closure;
use Orbel\Clock\SystemClock;
use Orbel\Composition\Discovery\ProjectClasses;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Composition\Package\InstalledPackages;
use Orbel\Composition\Package\Packages;
use Orbel\Composition\ProjectCleaning;
use Orbel\Composition\ProjectCommands;
use Orbel\Composition\ProjectContainer;
use Orbel\Composition\ProjectDatabases;
use Orbel\Composition\ProjectExports;
use Orbel\Composition\ProjectFacades;
use Orbel\Composition\ProjectJobs;
use Orbel\Composition\ProjectMetrics;
use Orbel\Composition\ProjectObjects;
use Orbel\Composition\ProjectRequests;
use Orbel\Composition\ProjectServers;
use Orbel\Composition\ProjectSessions;
use Orbel\Composition\ProjectStores;
use Orbel\Composition\ProjectWorker;
use Orbel\Composition\Substitutes;
use Orbel\Config\CoreSettings;
use Orbel\Console\Command;
use Orbel\Console\Process\SharedMemory;
use Orbel\Console\RunAction;
use Orbel\Console\WorkerCommand;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Server;
use Orbel\Jobs\Worker\PlaceShare;
use Orbel\Jobs\Worker\Worker;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\StartStep;
use Orbel\Observability\Metrics\Steps;

/** @internal */
final readonly class CompositionRoot
{
    private ProjectDatabases $databases;

    private ProjectNeeds $needs;

    private ProjectMetrics $metrics;

    public ProjectServers $servers;

    private ProjectSessions $sessions;

    private ProjectStores $stores;

    private ProjectContainer $container;

    private ProjectFacades $facades;

    public ProjectCommands $commands;

    public ProjectExports $exports;

    private ProjectJobs $jobs;

    public ProjectWorker $worker;

    private ProjectRequests $requests;

    private Substitutes $substitutes;

    public function __construct(
        private CoreSettings $settings,
        private ProjectFolder $project,
        ?Substitutes $substitutes = null,
    ) {
        $substitutes ??= Substitutes::none(new SystemClock());
        $this->substitutes = $substitutes;
        $this->needs = new ProjectNeeds($settings, $project);
        $this->exports = new ProjectExports($settings, Metrics::ofTheProgram());
        $tracer = $this->exports->tracer;
        $this->databases = new ProjectDatabases($settings, $project, $this->needs, $substitutes, $tracer);
        $this->metrics = new ProjectMetrics($this->needs, $this->databases);
        $this->stores = new ProjectStores($settings, $project, $this->databases->transaction, $substitutes);
        $this->sessions = new ProjectSessions($settings, $this->needs, $this->databases, $this->stores, $substitutes);
        $this->container = $this->withObjects();
        $this->facades = new ProjectFacades($settings, $this->needs, $this->databases, $this->stores, $substitutes);
        $this->commands = $this->atTheTerminal();
        $this->jobs = new ProjectJobs($this->needs, $this->databases, $this->facades->notifications($this->sessions));
        $this->worker = $this->inTheBackground();
        $this->requests = $this->withRequests();
        $this->servers = $this->listening();
    }

    private function listening(): ProjectServers
    {
        return new ProjectServers(
            $this->settings,
            $this->databases,
            $this->requests,
            $this->metrics,
            $this->exports,
            new ProjectCleaning($this->needs, $this->databases, $this->stores)->cleaning(),
        );
    }

    private function atTheTerminal(): ProjectCommands
    {
        return new ProjectCommands(
            $this->project,
            $this->needs,
            $this->databases,
            $this->stores,
            $this->sessions,
            $this->substitutes->clock,
            $this->container,
        );
    }

    private function withObjects(): ProjectContainer
    {
        $objects = new ProjectObjects(
            $this->settings,
            $this->project,
            $this->needs,
            $this->databases,
            $this->stores,
            $this->sessions,
            $this->substitutes,
        );

        return new ProjectContainer($this->project, $objects, $this->stores, $this->sessions);
    }

    private function inTheBackground(): ProjectWorker
    {
        return new ProjectWorker(
            $this->settings,
            $this->needs,
            $this->databases,
            $this->stores,
            $this->facades,
            $this->exports,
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
        );
    }

    /** @return array<string, Closure(): Command> by name: only the one that is asked reads the settings */
    public static function commands(CoreSettings $settings, ProjectFolder $project): array
    {
        $root = static fn(): self => self::checked($settings, $project);
        $rootWithSharedMemory = static fn(): self => self::withSharedMemory($settings, $project);

        return [
            'serve' => static function () use ($settings, $rootWithSharedMemory): Command {
                $root = $rootWithSharedMemory();

                return $root->commands->serve($settings, $root->workerCommand(...));
            },
            'worker' => static fn(): Command => $rootWithSharedMemory()->workerCommand(),
            'migrate' => static fn(): Command => $root()->commands->migrate($settings),
            'backup' => static fn(): Command => $root()->commands->backup($settings),
            'restore' => static fn(): Command => $root()->commands->restore(),
            'jobs' => static fn(): Command => $root()->commands->jobs(),
            'feature' => static fn(): Command => $root()->commands->feature(),
            'run' => static fn(): Command => $root()->runAction(),
            'routes' => static fn(): Command => ProjectCommands::routes($project),
        ];
    }

    /** Builds each class: a mistake of the project stops each command, such as a setting that one refuses (L9). */
    private static function checked(CoreSettings $settings, ProjectFolder $project): self
    {
        $settings->warnAboutMisspelledNames(Packages::settingNames(InstalledPackages::classes()));
        ProjectServers::checkSettings($settings);
        $root = new self($settings, $project);
        $root->app(Steps::ofAStart());

        return $root;
    }

    private static function withSharedMemory(CoreSettings $settings, ProjectFolder $project): self
    {
        SharedMemory::open();
        $root = self::checked($settings, $project);
        $root->exports->refusePrivateAddress();
        $root->stores->refuseWrongSettings();

        return $root;
    }

    public function server(Steps $start): Server
    {
        return $this->servers->ofTheApi($this->app($start)->handle(...));
    }

    public function app(Steps $start): App
    {
        $mappings = ProjectClasses::mappingsOf($this->project, $this->needs->routes);
        $start->enter(StartStep::Assembly);
        $this->facades->start();
        $build = $this->container->building($mappings);
        $this->jobs->actions($build);

        return $this->requests->app($build, $start);
    }

    private function workerCommand(): WorkerCommand
    {
        $this->databases->databaseCheck()->tolerateSilence($this->commands->refuseUnpreparedDatabase(...));

        return $this->worker->command($this->jobs->actions($this->actions()), $this->servers->healthOfTheWorker());
    }

    public function runAction(): RunAction
    {
        return $this->commands->run($this->actions());
    }

    /** A worker in the process that asks for it. */
    public function workerSharing(PlaceShare $share): Worker
    {
        return $this->worker->sharing($this->jobs->actions($this->actions()), $share);
    }

    /** @return Closure(class-string): object gives the actions of a program that answers no request */
    private function actions(): Closure
    {
        $this->facades->start();

        return $this->container->building(ProjectClasses::mappingsOf($this->project, $this->needs->routes));
    }
}

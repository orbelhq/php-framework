<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use Orbel\Composition\Discovery\ProjectClasses;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Config\CoreSettings;
use Orbel\Console\Approval;
use Orbel\Console\BackupCommand;
use Orbel\Console\DailyBackup;
use Orbel\Console\FeatureCommand;
use Orbel\Console\JobsCommand;
use Orbel\Console\MigrateCommand;
use Orbel\Console\RestoreCommand;
use Orbel\Console\RoutesCommand;
use Orbel\Console\RunAction;
use Orbel\Console\ServeCommand;
use Orbel\Console\WorkerCommand;
use Orbel\Jobs\Queue\JobDecisions;
use Orbel\Jobs\Queue\KnownJobs;
use Orbel\Jobs\Queue\QueueCheck;
use Orbel\Jobs\Scheduling\RequestedRuns;
use Orbel\Routing\Features\FeatureGuards;
use Orbel\Routing\Features\FeatureStore;
use Psr\Clock\ClockInterface;

/**
 * What a project does without answering requests.
 *
 * @internal
 */
final readonly class ProjectCommands
{
    public function __construct(
        private ProjectFolder $project,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
        private ProjectSessions $sessions,
        private ClockInterface $clock,
        private ProjectContainer $container,
    ) {}

    /** @param Closure(): WorkerCommand $worker */
    public function serve(CoreSettings $settings, Closure $worker): ServeCommand
    {
        return new ServeCommand(
            $settings,
            $this->databases->databaseCheck(),
            "{$this->project->root}/public",
            $this->sessions->chosenStore,
            $worker,
        );
    }

    public function migrate(CoreSettings $settings): MigrateCommand
    {
        return new MigrateCommand(
            new QueueCheck($this->databases->storedJobs(), KnownJobs::of($this->needs->jobs())),
            $this->databases->migrations(),
            $this->sessions->chosenStore,
            $this->needs->packages->renewals($this->databases->transaction),
            $settings->isLocal() ? null : new Approval($this->project->root),
        );
    }

    public function jobs(): JobsCommand
    {
        return new JobsCommand(
            $this->databases->storedJobs(),
            KnownJobs::of($this->needs->jobs()),
            new JobDecisions($this->databases->transaction),
            new RequestedRuns(
                $this->databases->transaction,
                $this->needs->schedules->all,
                $this->needs->listeners->all(),
            ),
        );
    }

    public function backup(CoreSettings $settings): BackupCommand
    {
        $ages = $this->databases->backupAges($this->clock);

        return new BackupCommand(
            $this->databases->backupFiles($this->clock),
            $ages,
            $settings->backupDays(),
            new DailyBackup($ages),
        );
    }

    public function restore(): RestoreCommand
    {
        return new RestoreCommand($this->databases->backupFiles($this->clock));
    }

    public function feature(): FeatureCommand
    {
        $this->databases->databaseCheck()->refuseMissingTable();
        $build = $this->container->building(ProjectClasses::mappingsOf($this->project, $this->needs->routes));
        $guards = new FeatureGuards($this->needs->guards(), $build);
        $store = new FeatureStore($this->databases->transaction, $this->clock, $guards);

        return new FeatureCommand($store, $this->needs->features, $this->clock);
    }

    /** @param Closure(class-string): object $build gives an action */
    public function run(Closure $build): RunAction
    {
        $this->refuseUnpreparedDatabase();
        $action = fn(string $name): object => $build(
            $this->project->action($name, $this->needs->packages->teamActions()),
        );

        return new RunAction(
            $action,
            $this->needs->routes,
            $this->databases->routeTransaction(),
            $this->stores->actionFiles,
            $this->clock,
        );
    }

    /** It needs no other object: a project without its settings answers too. */
    public static function routes(ProjectFolder $project): RoutesCommand
    {
        return new RoutesCommand(static fn(): string => ProjectSummary::written($project));
    }

    public function refuseUnpreparedDatabase(): void
    {
        $this->databases->databaseCheck()->refuseMissingTable();
        $this->sessions->chosenStore?->refuseChange();
    }
}

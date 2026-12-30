<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\Console\BackupCommand;
use Orbel\Console\FeatureCommand;
use Orbel\Console\JobsCommand;
use Orbel\Console\MigrateCommand;
use Orbel\Console\RestoreCommand;
use Orbel\Console\RunAction;
use Orbel\Console\WorkerCommand;
use Orbel\Jobs\Cleaning;
use Orbel\Jobs\JobAction;
use Orbel\Jobs\JobDecisions;
use Orbel\Jobs\JobQueue;
use Orbel\Jobs\JobRunner;
use Orbel\Jobs\KnownJobs;
use Orbel\Jobs\PlaceShare;
use Orbel\Jobs\QueueCheck;
use Orbel\Jobs\RequestedRuns;
use Orbel\Jobs\Scheduler;
use Orbel\Jobs\TimedWork;
use Orbel\Jobs\WaitingJobs;
use Orbel\Jobs\Worker;
use Orbel\Jobs\WorkerGroup;
use Orbel\Jobs\WorkerHealth;
use Orbel\Jobs\WorkerSignals;
use Orbel\Observability\MemoryLimit;
use Orbel\Routing\FeatureStore;
use Orbel\Security\PrivateFolder;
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
        private ProjectSessions $sessions,
        private Cleaning $cleaning,
        private ProjectFacades $facades,
        private ClockInterface $clock,
    ) {}

    public function migrate(): MigrateCommand
    {
        return new MigrateCommand(
            new QueueCheck($this->databases->storedJobs(), KnownJobs::of($this->needs->jobs())),
            $this->databases->migrations(),
            $this->sessions->chosenStore,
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

    public function backup(): BackupCommand
    {
        return new BackupCommand($this->databases->backupFiles($this->clock));
    }

    public function restore(): RestoreCommand
    {
        return new RestoreCommand($this->databases->backupFiles($this->clock));
    }

    public function feature(): FeatureCommand
    {
        $this->databases->databaseCheck()->refuseMissingTable();
        $store = new FeatureStore($this->databases->transaction, $this->clock);

        return new FeatureCommand($store, $this->needs->features, $this->clock);
    }

    /** @param Closure(class-string): object $build gives an action */
    public function run(Closure $build): RunAction
    {
        $this->refuseUnpreparedDatabase();
        $action = fn(string $name): object => $build($this->project->action($name));

        return new RunAction($action, $this->needs->routes, $this->databases->routeTransaction(), $this->clock);
    }

    /** @param Closure(class-string): object $build gives an action */
    public function worker(Closure $build, WorkerHealth $health, MemoryLimit $memory): WorkerCommand
    {
        $this->databases->databaseCheck()->tolerateSilence($this->refuseUnpreparedDatabase(...));
        $actions = new ProjectJobs($this->needs, $this->databases)->actions($build);
        // Only one worker has this address, so the next one takes the same files.
        $files = PrivateFolder::in(sys_get_temp_dir()) . '/worker-' . hash('xxh128', $health->address);
        $places = WorkerGroup::places($this->databases->main->engine);
        $share = new PlaceShare($files, max(1, intdiv($places, 2)));

        return new WorkerCommand(
            $this->workerOf($actions, $share),
            $health,
            $files,
            $places,
            $this->databases->reads,
            $memory,
        );
    }

    private function refuseUnpreparedDatabase(): void
    {
        $this->databases->databaseCheck()->refuseMissingTable();
        $this->sessions->chosenStore?->refuseChange();
    }

    public function timedWork(): TimedWork
    {
        [$reads, $transaction] = [$this->databases->reads, $this->databases->transaction];
        $scheduler = new Scheduler($reads, $transaction, $this->needs->schedules->all);

        return new TimedWork($scheduler, $this->cleaning, $this->clock);
    }

    /** @param list<JobAction> $actions */
    public function workerOf(array $actions, PlaceShare $share): Worker
    {
        [$transaction, $reads] = [$this->databases->transaction, $this->databases->reads];
        $waiting = new WaitingJobs($reads, $this->databases->main->engine, $actions);
        $queue = new JobQueue($transaction);
        $signals = new WorkerSignals();
        $runner = new JobRunner(
            $transaction,
            $reads,
            $queue,
            $this->facades->callTime,
            $this->facades->jobCalls,
            $signals,
            $this->clock,
        );

        return new Worker($this->timedWork(), $waiting, $queue, $runner, $signals, $share, $this->clock);
    }
}

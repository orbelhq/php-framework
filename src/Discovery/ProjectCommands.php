<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\Console\BackupCommand;
use Orbel\Console\FeatureCommand;
use Orbel\Console\MigrateCommand;
use Orbel\Console\RestoreCommand;
use Orbel\Console\RunAction;
use Orbel\Console\WorkerCommand;
use Orbel\Http\Client\CallTime;
use Orbel\Jobs\JobQueue;
use Orbel\Jobs\JobRunner;
use Orbel\Jobs\WaitingJobs;
use Orbel\Jobs\Worker;
use Orbel\Jobs\WorkerSignals;
use Orbel\Routing\FeatureStore;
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
        private ClockInterface $clock,
    ) {}

    public function migrate(): MigrateCommand
    {
        return new MigrateCommand($this->databases->migrations(), $this->sessions->chosenStore);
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
        $action = fn(string $name): object => $build($this->project->action($name));

        return new RunAction($action, $this->needs->routes, $this->databases->routeTransaction(), $this->clock);
    }

    /** @param Closure(class-string): object $build gives an action */
    public function worker(Closure $build, CallTime $callTime): WorkerCommand
    {
        [$transaction, $reads] = [$this->databases->transaction, $this->databases->reads];
        $waiting = new WaitingJobs($reads, $this->databases->main->engine);
        $queue = new JobQueue($transaction);
        $signals = new WorkerSignals();
        $runner = new JobRunner($transaction, $reads, $queue, $callTime, $signals, $this->clock);
        $actions = $this->needs->listeningActions($build);

        return new WorkerCommand(new Worker($waiting, $queue, $runner, $signals, $this->clock, $actions));
    }
}

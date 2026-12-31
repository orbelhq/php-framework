<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Config\CoreSettings;
use Orbel\Console\WorkerCommand;
use Orbel\Jobs\Execution\JobAction;
use Orbel\Jobs\Execution\JobAttempts;
use Orbel\Jobs\Execution\JobExecution;
use Orbel\Jobs\Execution\JobRunner;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Queue\JobQueue;
use Orbel\Jobs\Queue\LateJobs;
use Orbel\Jobs\Queue\WaitingJobs;
use Orbel\Jobs\Scheduling\Scheduler;
use Orbel\Jobs\Worker\ExportProcess;
use Orbel\Jobs\Worker\PlaceShare;
use Orbel\Jobs\Worker\TimedWork;
use Orbel\Jobs\Worker\Worker;
use Orbel\Jobs\Worker\WorkerGroup;
use Orbel\Jobs\Worker\WorkerHealth;
use Orbel\Security\PrivateFolder;
use Psr\Clock\ClockInterface;

/**
 * Builds what does the background work of a project.
 *
 * @internal
 */
final readonly class ProjectWorker
{
    public function __construct(
        private CoreSettings $settings,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
        private ProjectFacades $facades,
        private ProjectExports $exports,
        private ClockInterface $clock,
    ) {}

    /** @param list<JobAction> $actions what the jobs do */
    public function command(array $actions, WorkerHealth $health): WorkerCommand
    {
        // Only one worker has this address, so the next one takes the same files.
        $files = PrivateFolder::in(sys_get_temp_dir()) . '/worker-' . hash('xxh128', $health->address);
        $places = WorkerGroup::places($this->databases->main->engine);
        $share = new PlaceShare($files, max(1, intdiv($places, 2)));

        return new WorkerCommand(
            $this->sharing($actions, $share),
            $health,
            $files,
            $places,
            $this->databases->reads,
            $this->settings->memoryLimit(),
            new ExportProcess($this->exports->sender),
        );
    }

    public function timedWork(): TimedWork
    {
        [$reads, $transaction] = [$this->databases->reads, $this->databases->transaction];
        $scheduler = new Scheduler($reads, $transaction, $this->needs->schedules->all);
        $cleaning = new ProjectCleaning($this->needs, $this->databases, $this->stores)->cleaning();

        return new TimedWork($scheduler, $cleaning, $this->clock);
    }

    /** @param list<JobAction> $actions what the jobs do */
    public function sharing(array $actions, PlaceShare $share): Worker
    {
        $waiting = new WaitingJobs($this->databases->reads, $this->databases->main->engine, $actions);
        $queue = new JobQueue($this->databases->transaction);
        $signals = new WorkerSignals();
        $attempts = new JobAttempts(
            $this->runner($queue, $signals),
            $this->stores->actionFiles,
            $queue,
            new LateJobs($this->databases->transaction, $queue, $this->clock),
            $this->exports->tracer,
            $this->clock,
        );

        return new Worker($this->timedWork(), $waiting, $queue, $attempts, $signals, $share);
    }

    private function runner(JobQueue $queue, WorkerSignals $signals): JobRunner
    {
        return new JobRunner(
            $this->databases->transaction,
            $this->databases->reads,
            $queue,
            new JobExecution(
                $this->facades->callTime,
                $this->facades->jobCalls,
                $this->facades->choices,
                $queue,
                $signals,
                $this->clock,
            ),
            $signals,
        );
    }
}

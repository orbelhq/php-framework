<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\Config\CoreSettings;
use Orbel\Console\WorkerCommand;
use Orbel\Jobs\ExportProcess;
use Orbel\Jobs\JobAttempts;
use Orbel\Jobs\JobExecution;
use Orbel\Jobs\JobQueue;
use Orbel\Jobs\JobRunner;
use Orbel\Jobs\LateJobs;
use Orbel\Jobs\PlaceShare;
use Orbel\Jobs\Scheduler;
use Orbel\Jobs\TimedWork;
use Orbel\Jobs\WaitingJobs;
use Orbel\Jobs\Worker;
use Orbel\Jobs\WorkerGroup;
use Orbel\Jobs\WorkerHealth;
use Orbel\Jobs\WorkerSignals;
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

    /** @param Closure(class-string): object $build gives an action */
    public function command(Closure $build, WorkerHealth $health): WorkerCommand
    {
        // Only one worker has this address, so the next one takes the same files.
        $files = PrivateFolder::in(sys_get_temp_dir()) . '/worker-' . hash('xxh128', $health->address);
        $places = WorkerGroup::places($this->databases->main->engine);
        $share = new PlaceShare($files, max(1, intdiv($places, 2)));

        return new WorkerCommand(
            $this->sharing($build, $share),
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

    /** @param Closure(class-string): object $build gives an action */
    public function sharing(Closure $build, PlaceShare $share): Worker
    {
        $mailServer = $this->facades->mailServer();
        $actions = new ProjectJobs($this->settings, $this->needs, $this->databases, $mailServer)->actions($build);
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

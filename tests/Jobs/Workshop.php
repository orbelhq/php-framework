<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Closure;
use Orbel\Application\Caller;
use Orbel\Clock\SystemClock;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceChoices;
use Orbel\Jobs\Events\EventMetrics;
use Orbel\Jobs\Events\Listeners;
use Orbel\Jobs\Events\SqlOutbox;
use Orbel\Jobs\Execution\Job;
use Orbel\Jobs\Execution\JobAction;
use Orbel\Jobs\Execution\JobAttempts;
use Orbel\Jobs\Execution\JobExecution;
use Orbel\Jobs\Execution\JobRunner;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Queue\JobQueue;
use Orbel\Jobs\Queue\LateJobs;
use Orbel\Jobs\Queue\WaitingJobs;
use Orbel\Jobs\Scheduling\Scheduler;
use Orbel\Jobs\Worker\Cleaning;
use Orbel\Jobs\Worker\Heartbeat;
use Orbel\Jobs\Worker\PlaceShare;
use Orbel\Jobs\Worker\TimedWork;
use Orbel\Jobs\Worker\Worker;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadBaked;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Persistence\TestDatabase;
use RuntimeException;

/** A database, the listeners of a test, and workers that do their jobs. */
final readonly class Workshop
{
    /** @var list<JobAction> */
    public array $actions;

    private Listeners $listeners;

    /**
     * @param list<Listen> $listeners
     * @param Closure(Caller, BreadId): void $sale what `SellBread` does
     */
    public function __construct(
        public TestDatabase $base,
        array $listeners,
        Closure $sale,
        private ?ServiceChoices $choices = null,
    ) {
        $heard = array_unique(array_column($listeners, 'event'));
        $events = array_filter(
            [BreadBaked::class, BreadSold::class],
            static fn(string $event): bool => in_array(substr((string) strrchr($event, '\\'), 1), $heard, true),
        );
        $this->listeners = Listeners::of($listeners, array_values($events));
        $build = static fn(string $action): object => $action === SellBread::class
            ? new SellBread($sale)
            : new $action();
        $this->actions = array_map(
            static fn(Listen $listener): JobAction => JobAction::of($listener, $build),
            $listeners,
        );
    }

    /** @param Closure(Caller, BreadId): void $sale */
    public static function selling(TestDatabase $base, Closure $sale): self
    {
        return new self($base, Declared::by(static fn(): Listen => Listen::to('BreadSold', SellBread::class)), $sale);
    }

    /**
     * @param Closure(Listen): Listen $choose what its listener adds
     * @param Closure(Caller, BreadId): void $sale
     */
    public static function sellingWith(TestDatabase $base, Closure $choose, Closure $sale): self
    {
        $declare = static fn(): Listen => $choose(Listen::to('BreadSold', SellBread::class));

        return new self($base, Declared::by($declare), $sale);
    }

    public function choosing(ServiceChoices $choices): self
    {
        return clone($this, ['choices' => $choices]);
    }

    /** @param non-empty-list<object>|null $events a sale of this bread when there is none */
    public function record(string $bread, ?array $events = null): void
    {
        $outbox = new SqlOutbox($this->base->transaction, $this->listeners, new EventMetrics(Metrics::empty()));
        $events ??= [new BreadSold(new BreadId($bread))];
        $this->base->transaction->run(static fn() => $outbox->add("breads {$bread}", $events));
    }

    /** Its worker does a job, when there is one. */
    public function work(WorkerSignals $signals = new WorkerSignals()): bool
    {
        return $this->worker($signals)->workOnce(self::heartbeat()) !== null;
    }

    public function worker(WorkerSignals $signals = new WorkerSignals(), Tracer $tracer = new Tracer()): Worker
    {
        return new Worker(
            $this->timedWork(),
            $this->waiting(),
            $this->queue(),
            new JobAttempts(
                $this->runner(signals: $signals),
                $this->base->actionFiles,
                $this->queue(),
                new LateJobs($this->base->transaction, $this->queue(), new SystemClock()),
                $tracer,
                new SystemClock(),
            ),
            $signals,
            new PlaceShare(self::folder(), 2),
        );
    }

    private function timedWork(): TimedWork
    {
        [$database, $transaction] = [$this->base->readSide, $this->base->transaction];

        return new TimedWork(
            new Scheduler($database, $transaction, []),
            new Cleaning($database, $this->base->connection->engine, $transaction, []),
            new SystemClock(),
        );
    }

    /** The worker listens to this program. */
    public static function heartbeat(): Heartbeat
    {
        return new Heartbeat(self::folder() . '/place', posix_getppid());
    }

    public static function folder(): string
    {
        $folder = sys_get_temp_dir() . '/workshop-' . posix_getpid();

        if (!is_dir($folder)) {
            mkdir($folder);
        }

        return $folder;
    }

    public function runner(
        CallTime $callTime = new CallTime(),
        JobCalls $jobCalls = new JobCalls(),
        WorkerSignals $signals = new WorkerSignals(),
    ): JobRunner {
        [$transaction, $reads] = [$this->base->transaction, $this->base->readSide];

        return new JobRunner(
            $transaction,
            $reads,
            $this->queue(),
            new JobExecution(
                $callTime,
                $jobCalls,
                $this->choices ?? new ServiceChoices(new JobCalls(), static fn(): int => 1),
                $this->queue(),
                $signals,
                new SystemClock(),
            ),
            $signals,
        );
    }

    public function waiting(): WaitingJobs
    {
        return new WaitingJobs($this->base->readSide, $this->base->connection->engine, $this->actions);
    }

    /** @return list<string> the actions that have a job to do now */
    public function ready(): array
    {
        return array_map(
            static fn(JobAction $action): string => $action->declared->name,
            $this->waiting()->ready(),
        );
    }

    /** The first listener takes a job. */
    public function take(): Job
    {
        return $this->tryToTake() ?? throw new RuntimeException('The first listener has nothing to do.');
    }

    public function tryToTake(?TestDatabase $by = null): ?Job
    {
        return new JobQueue($by->transaction ?? $this->base->transaction)->take($this->firstAction()->declared);
    }

    public function firstAction(): JobAction
    {
        return $this->actions[0] ?? throw new RuntimeException('Nobody listens.');
    }

    public function queue(): JobQueue
    {
        return new JobQueue($this->base->transaction);
    }

    /** @return list<Row> the jobs that are still there, the first event first */
    public function jobs(): array
    {
        $sql = 'SELECT * FROM background_jobs ORDER BY aggregate, position, action';

        return $this->base->connection->rows(Statement::of($sql, []));
    }

    public function firstJob(): Row
    {
        return $this->jobs()[0] ?? throw new RuntimeException('No job is left.');
    }
}

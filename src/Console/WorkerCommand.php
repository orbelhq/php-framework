<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Config\MemoryLimit;
use Orbel\Console\Process\ServerProcess;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Worker\ExportProcess;
use Orbel\Jobs\Worker\Heartbeat;
use Orbel\Jobs\Worker\MetricsServer;
use Orbel\Jobs\Worker\Worker;
use Orbel\Jobs\Worker\WorkerGroup;
use Orbel\Jobs\Worker\WorkerHealth;
use Orbel\Persistence\Connection\ReadSide;
use Override;

/** @internal */
final readonly class WorkerCommand implements Command
{
    private const float SECONDS_BETWEEN_TWO_LOOKS = 0.1;

    /** @param string $files how the names of the files of this worker begin */
    public function __construct(
        private Worker $worker,
        private WorkerHealth $health,
        private string $files,
        private int $places,
        private ReadSide $database,
        private MemoryLimit $memory,
        private ExportProcess $exports,
    ) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $this->work(new WorkerSignals(), $this->prepare(), static function (): void {});
    }

    /** @param Closure(): void $serve becomes the server */
    public function runWithServer(Closure $serve): void
    {
        $signals = new WorkerSignals();
        $metrics = $this->prepare();
        $server = ServerProcess::start(static fn() => $metrics->closeThen($serve), $signals);

        try {
            $this->work($signals, $metrics, $server->look(...));
        } finally {
            $signals->stop();
            $server->waitForEnd();
        }
    }

    private function prepare(): MetricsServer
    {
        // The checks of the start opened it, and a process never shares its connection.
        $this->database->close();

        return MetricsServer::listen($this->health->address);
    }

    /** @param Closure(): void $look at what lives next to the worker */
    private function work(WorkerSignals $signals, MetricsServer $metrics, Closure $look): void
    {
        $this->memory->apply();
        $doJobs = fn(Heartbeat $heartbeat) => $metrics->closeThen(fn() => $this->worker->run($heartbeat));
        $group = new WorkerGroup($this->files, $this->places, $signals, $doJobs);
        $answer = fn(string $path): OutgoingResponse => $this->health->answer($path, $group);

        $group->run(function () use ($metrics, $answer, $look): void {
            $metrics->serve(self::SECONDS_BETWEEN_TWO_LOOKS, $answer);
            $this->exports->look($metrics->closeThen(...));
            $look();
        }, $this->memory);
        $this->exports->sendTheRest();
    }
}

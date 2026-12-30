<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Http\Message\Response;
use Orbel\Jobs\Heartbeat;
use Orbel\Jobs\MetricsServer;
use Orbel\Jobs\Worker;
use Orbel\Jobs\WorkerGroup;
use Orbel\Jobs\WorkerHealth;
use Orbel\Jobs\WorkerSignals;
use Orbel\Persistence\ReadSide;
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
    ) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $server = MetricsServer::listen($this->health->address);
        $group = new WorkerGroup(
            $this->files,
            $this->places,
            new WorkerSignals(),
            fn(Heartbeat $heartbeat) => $server->closeThen(fn() => $this->worker->run($heartbeat)),
        );
        $answer = fn(string $path): Response => $this->health->answer($path, $group);

        // The checks of the start opened it, and a process never shares its connection.
        $this->database->close();
        $group->run(static fn() => $server->serve(self::SECONDS_BETWEEN_TWO_LOOKS, $answer));
    }
}

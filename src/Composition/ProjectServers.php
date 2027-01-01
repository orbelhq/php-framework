<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use Orbel\Config\CoreSettings;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\BusyServer;
use Orbel\Http\Server\Exchange\Exchanges;
use Orbel\Http\Server\Exchange\Origins;
use Orbel\Http\Server\Exchange\Proxies;
use Orbel\Http\Server\Server;
use Orbel\Jobs\Worker\Cleaning;
use Orbel\Jobs\Worker\WorkerHealth;
use Orbel\Observability\Metrics\Steps;
use Orbel\Security\Limits\Servers;

/**
 * Builds what listens to the callers of a project, in one thread.
 *
 * @internal
 */
final readonly class ProjectServers
{
    public function __construct(
        private CoreSettings $settings,
        private ProjectDatabases $databases,
        private ProjectRequests $requests,
        private ProjectMetrics $metrics,
        private ProjectExports $exports,
        private Cleaning $cleaning,
    ) {}

    public static function checkSettings(CoreSettings $settings): void
    {
        $settings->check();
        Proxies::at($settings->trustedProxies());
        Origins::of($settings->allowedOrigins());
    }

    /** @param Closure(Request, Steps): OutgoingResponse $response */
    public function ofTheApi(Closure $response): Server
    {
        return $this->answering($response, function (): void {
            new Servers($this->databases->transaction)->refresh();
            $this->cleaning->runAfterAnAnswer();
        });
    }

    /**
     * @param Closure(Request, Steps): OutgoingResponse $response
     * @param Closure(): void $workAfterAnAnswer
     */
    private function answering(Closure $response, Closure $workAfterAnAnswer): Server
    {
        $exchanges = new Exchanges(
            $this->settings->isLocal(),
            Proxies::at($this->settings->trustedProxies()),
            Origins::of($this->settings->allowedOrigins()),
            $this->metrics->requests,
            $this->exports->tracer,
        );

        return new Server(
            $response,
            $workAfterAnAnswer,
            $this->databases->reads->stopWaiting(...),
            $exchanges,
            $this->settings->memoryLimit(),
        );
    }

    /** Shows the numbers of all the threads (O17). */
    public function ofTheMetrics(): Server
    {
        return $this->answering($this->metrics->answer(...), static function (): void {});
    }

    public function ofTheRequestsThatWaitedTooLong(): Server
    {
        $busy = new BusyServer($this->requests->addresses());

        return $this->answering($busy->refuse(...), static function (): void {});
    }

    /** The server calls itself each second, and this thread sends what the others kept (O25). */
    public function ofTheExports(): Server
    {
        return $this->answering(
            static fn(): OutgoingResponse => new OutgoingResponse(204),
            $this->exports->sender->send(...),
        );
    }

    public function healthOfTheWorker(): WorkerHealth
    {
        return new WorkerHealth(
            $this->settings->workerMetricsAddress(),
            $this->readinessOfTheWorker(...),
            $this->metrics->ofTheWorker(...),
        );
    }

    /** The process that answers ends just after, and would not say that its connection is gone. */
    private function readinessOfTheWorker(): OutgoingResponse
    {
        try {
            return $this->requests->readiness()->answer();
        } finally {
            $this->databases->reads->close();
        }
    }
}

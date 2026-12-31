<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;
use LogicException;
use Override;

/** @internal */
final readonly class HttpClient implements Client
{
    /**
     * @param list<string> $privateHosts each `machine:port` of the network of the project
     * @param Closure(): bool $isInTransaction
     */
    public function __construct(
        private array $privateHosts,
        private Closure $isInTransaction,
        private CallTrace $trace,
        private CallTime $time,
        private JobCalls $jobCalls,
        private Breaker $breaker,
        private CallMetrics $metrics,
    ) {}

    #[Override]
    public function send(HttpRequest $request): HttpResponse
    {
        if (($this->isInTransaction)()) {
            throw new LogicException(
                'A transaction does not wait for a service. Write ->outsideTransaction() on the route, '
                . 'call the service, then store what it said with UnitOfWork (T8).',
            );
        }

        if ($this->time->isLimited && !$this->jobCalls->isInAJob) {
            $request->options->refuseMoreThanUsual();
        }

        $end = $this->time->end($request->options->seconds);
        $address = ServiceAddress::of($request->url, $this->privateHosts);
        $service = $address->hostAndPort;
        $request = $this->jobCalls->numbered($request, $service);
        $watched = $this->watched($service, $request);
        $watched->letThrough();
        $machine = $watched->around($address->lookUp(...));
        $call = fn(): HttpResponse => $this->call($machine, $request, $end);

        // The queue tries again: two levels would multiply the calls.
        return $request->canBeRepeated() && !$this->jobCalls->isInAJob
            ? new Retries($watched->isPaused(...), $end)->run($request, $call)
            : $call();
    }

    /** @param int $end as `hrtime()` says it */
    private function call(CheckedAddress $address, HttpRequest $request, int $end): HttpResponse
    {
        $service = $address->hostAndPort;
        $watched = $this->watched($service, $request);
        $transfer = new Transfer($address, $end, $request->options);
        $start = hrtime(true);
        $response = $watched->around(fn(): HttpResponse => $this->trace->around(
            $service,
            $request->method,
            static fn(string $traceparent): HttpResponse => $transfer->run($request, $traceparent),
        ));
        $watched->note($start, $response);

        return $response->orThrow("{$service} answered {$response->status}.");
    }

    private function watched(string $service, HttpRequest $request): WatchedService
    {
        return new WatchedService($this->breaker, $this->metrics, $service, $request);
    }
}

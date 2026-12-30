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
            $request->limits->refuseMoreThanUsual();
        }

        $end = $this->time->end($request->limits->seconds);
        $address = ServiceAddress::of($request->url, $this->privateHosts);
        $service = $address->hostAndPort;
        $request = $this->jobCalls->numbered($request, $service);
        $this->breaker->letThrough($service);
        $machine = $this->watched($service, $address->lookUp(...));
        $call = fn(): HttpResponse => $this->call($machine, $request, $end);

        // The queue tries again: two levels would multiply the calls.
        return $request->canBeRepeated() && !$this->jobCalls->isInAJob
            ? new Retries(fn(): bool => $this->breaker->isOpen($service), $end)->run($request, $call)
            : $call();
    }

    /** @param int $end as `hrtime()` says it */
    private function call(CheckedAddress $address, HttpRequest $request, int $end): HttpResponse
    {
        $service = $address->hostAndPort;
        $transfer = new Transfer($address, $end, $request->limits->megabytes);
        $start = hrtime(true);
        $response = $this->watched($service, fn(): HttpResponse => $this->trace->around(
            $service,
            $request->method,
            static fn(string $traceparent): HttpResponse => $transfer->run($request, $traceparent),
        ));
        $this->note($service, $start, $response);

        return $response->orThrow("{$service} answered {$response->status}.");
    }

    /**
     * @template T
     * @param Closure(): T $step
     * @return T
     */
    private function watched(string $service, Closure $step): mixed
    {
        $start = hrtime(true);

        try {
            return $step();
        } catch (ServiceFailed|ServiceUnavailable $error) {
            $this->note($service, $start, $error->response);

            throw $error;
        }
    }

    private function note(string $service, int $start, ?HttpResponse $response): void
    {
        $this->metrics->observe($service, $start, $response);
        $response !== null && $response->status < 500
            ? $this->breaker->noteAnswer($service)
            : $this->breaker->noteFailure($service);
    }
}

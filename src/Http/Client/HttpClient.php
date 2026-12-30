<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;
use LogicException;

/** @internal */
final readonly class HttpClient
{
    private const int SECONDS = 10;

    /** The service answers that it did nothing. */
    private const array NOTHING_DONE = [401, 402, 403, 429, 503];

    /**
     * @param list<string> $privateHosts each `machine:port` of the network of the project
     * @param Closure(): bool $isInTransaction
     * @param Closure(): string $traceparent of the request that calls, empty when there is none
     */
    public function __construct(
        private array $privateHosts,
        private Closure $isInTransaction,
        private Closure $traceparent,
        private Breaker $breaker,
    ) {}

    public function send(HttpRequest $request): HttpResponse
    {
        if (($this->isInTransaction)()) {
            throw new LogicException(
                'A transaction does not wait for a service. Write ->outsideTransaction() on the route, '
                . 'call the service, then store what it said with UnitOfWork (T8).',
            );
        }

        $end = hrtime(true) + self::SECONDS * 1_000_000_000;
        $address = ServiceAddress::of($request->url, $this->privateHosts);
        $service = $address->hostAndPort;
        $this->breaker->letThrough($service);
        $machine = $this->watched($service, $address->lookUp(...));
        $call = fn(): HttpResponse => $this->call($machine, $request, $end);

        return $request->canBeRepeated()
            ? new Retries(fn(): bool => $this->breaker->isOpen($service), $end)->run($call)
            : $call();
    }

    /** @param int $end as `hrtime()` says it */
    private function call(CheckedAddress $address, HttpRequest $request, int $end): HttpResponse
    {
        $service = $address->hostAndPort;
        $transfer = new Transfer($address, $end);
        $response = $this->watched($service, fn(): HttpResponse => $transfer->run($request, ($this->traceparent)()));
        $this->note($service, $response);

        return self::accepted($response, "{$service} answered {$response->status}.");
    }

    /**
     * @template T
     * @param Closure(): T $step
     * @return T
     */
    private function watched(string $service, Closure $step): mixed
    {
        try {
            return $step();
        } catch (ServiceFailed|ServiceUnavailable $error) {
            $this->note($service, $error->response);

            throw $error;
        }
    }

    private function note(string $service, ?HttpResponse $response): void
    {
        $response !== null && $response->status < 500
            ? $this->breaker->noteAnswer($service)
            : $this->breaker->noteFailure($service);
    }

    private static function accepted(HttpResponse $response, string $says): HttpResponse
    {
        if ($response->status >= 200 && $response->status < 300) {
            return $response;
        }

        throw in_array($response->status, self::NOTHING_DONE, true)
            ? new ServiceUnavailable($says, $response)
            : new ServiceFailed($says, $response);
    }
}

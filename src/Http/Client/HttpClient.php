<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;
use LogicException;

/** @internal */
final readonly class HttpClient
{
    private const int MILLISECONDS = 10_000;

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
    ) {}

    public function send(HttpRequest $request): HttpResponse
    {
        if (($this->isInTransaction)()) {
            throw new LogicException(
                'A transaction does not wait for a service. Write ->outsideTransaction() on the route, '
                . 'call the service, then store what it said with UnitOfWork (T8).',
            );
        }

        $start = hrtime(true);
        $address = ServiceAddress::of($request->url, $this->privateHosts);
        $spent = intdiv(hrtime(true) - $start, 1_000_000);
        $response = new Transfer($address, max(1, self::MILLISECONDS - $spent))->run($request, ($this->traceparent)());

        if ($response->status >= 200 && $response->status < 300) {
            return $response;
        }

        $says = "{$address->hostAndPort} answered {$response->status}.";

        throw in_array($response->status, self::NOTHING_DONE, true)
            ? new ServiceUnavailable($says, $response)
            : new ServiceFailed($says, $response);
    }
}

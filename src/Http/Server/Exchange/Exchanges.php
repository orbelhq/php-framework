<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Steps;
use Orbel\Observability\Tracing\Tracer;

/**
 * Opens an exchange with the caller that FrankenPHP gives to this thread.
 *
 * @internal
 */
final readonly class Exchanges
{
    public function __construct(
        private bool $isLocal,
        private Proxies $proxies,
        private Origins $origins,
        private RequestMetrics $metrics,
        private Tracer $tracer,
    ) {}

    public function open(): Exchange
    {
        $steps = Steps::ofARequest(self::waiting());
        $request = $this->request();

        return new Exchange(
            $request,
            $steps,
            $this->isLocal,
            $this->origins,
            $this->metrics,
            RequestTrace::begin($this->tracer, $request->header('traceparent')),
            new Sending(static fn(): bool => connection_aborted() === 1, new Shutdown()->hasBegun(...)),
        );
    }

    private function request(): Request
    {
        $headers = [];

        foreach (array_filter(getallheaders(), is_string(...)) as $name => $value) {
            // PHP makes a number of a name such as `123`.
            $headers[strtolower((string) $name)] = $value;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $url = $_SERVER['REQUEST_URI'] ?? null;
        $connected = $_SERVER['REMOTE_ADDR'] ?? null;

        return new Request(
            is_string($method) ? $method : '',
            is_string($url) ? $url : '',
            $headers,
            IncomingBody::ofTheRequest(),
            $this->proxies->clientIp(is_string($connected) ? $connected : '', $headers['x-forwarded-for'] ?? ''),
        );
    }

    /** @return int in nanoseconds, since Caddy received the request: the Caddyfile gives this time, never the caller */
    private static function waiting(): int
    {
        $arrival = $_SERVER['ARRIVED_AT_MS'] ?? null;
        $milliseconds = is_numeric($arrival) ? floor(microtime(true) * 1_000) - (float) $arrival : 0;

        // The clock of the machine can go back.
        return max(0, (int) ($milliseconds * 1_000_000));
    }
}

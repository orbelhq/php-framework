<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Observability\Steps;
use Orbel\Observability\Tracer;
use Throwable;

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
            self::body(...),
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

    private static function body(int $maxBytes): string
    {
        try {
            return (string) file_get_contents('php://input', length: max(0, $maxBytes));
        } catch (Throwable) {
            // FrankenPHP refuses to read a body that the caller did not finish.
            throw new Problem(400, 'invalid_json', 'The body stopped before its end.');
        }
    }
}

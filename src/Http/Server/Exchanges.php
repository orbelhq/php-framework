<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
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
    ) {}

    public function open(): Exchange
    {
        return new Exchange($this->request(), $this->isLocal, $this->origins, $this->metrics);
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

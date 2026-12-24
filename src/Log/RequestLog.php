<?php

declare(strict_types=1);

namespace Orbel\Log;

use Orbel\Http\RequestPath;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * One line per request in the log, at the level of `ACCESS_LOG_LEVEL`:
 * `GET /v1/users 200 3.1 ms {"request_id":"9f2c1ab3e4d5f607"}`.
 * The query string is left out, as it can hold secrets.
 */
final readonly class RequestLog
{
    public function __construct(private LoggerInterface $logger, private string $level) {}

    public function write(ServerRequestInterface $request, ResponseInterface $response, float $milliseconds): void
    {
        $this->logger->log($this->level, sprintf(
            '%s %s %d %.1f ms',
            $request->getMethod(),
            RequestPath::of($request),
            $response->getStatusCode(),
            $milliseconds,
        ), self::context($request));
    }

    /**
     * What every line of a request carries: its `request_id`, and its `trace_id` when it belongs to a trace.
     *
     * @return array<string, string>
     */
    public static function context(ServerRequestInterface $request): array
    {
        $id = $request->getAttribute(RequestId::class);
        $trace = $request->getAttribute(TraceId::class);

        return ($id instanceof RequestId ? ['request_id' => $id->value] : [])
            + ($trace instanceof TraceId ? ['trace_id' => $trace->value] : []);
    }
}

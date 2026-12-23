<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * One line per request in the log, for development: `GET /v1/users 200 3.1 ms {"request_id":"9f2c1ab3e4d5f607"}`.
 * The query string is left out, as it can hold secrets.
 */
final readonly class RequestLog
{
    public function __construct(private LoggerInterface $logger) {}

    public function write(ServerRequestInterface $request, ResponseInterface $response, float $milliseconds): void
    {
        $id = $request->getAttribute(RequestId::class);
        $this->logger->info(sprintf(
            '%s %s %d %.1f ms',
            $request->getMethod(),
            $request->getUri()->getPath(),
            $response->getStatusCode(),
            $milliseconds,
        ), $id instanceof RequestId ? ['request_id' => $id->value] : []);
    }
}

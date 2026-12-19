<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * One readable line per request, for development: `19:40:01 GET /v1/users 200 3.1 ms 9f2c1ab3e4d5f607`.
 * The query string is left out, as it can hold secrets.
 */
final readonly class RequestLog
{
    public function __construct(private string $file = 'php://stderr') {}

    public function write(
        ServerRequestInterface $request,
        ResponseInterface $response,
        RequestId $id,
        float $milliseconds,
    ): void {
        $line = sprintf(
            "%s %s %s %d %.1f ms %s\n",
            gmdate('H:i:s'),
            $request->getMethod(),
            $request->getUri()->getPath(),
            $response->getStatusCode(),
            $milliseconds,
            $id->value,
        );

        file_put_contents($this->file, $line, FILE_APPEND);
    }
}

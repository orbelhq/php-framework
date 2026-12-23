<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Http\RequestId;
use Orbel\Http\RequestLog;
use Orbel\Http\TraceId;
use Orbel\Log\Logger;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * The life of a request: its ids, its response, and its line in the log.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Dispatcher
{
    public function __construct(
        private LoggerInterface $logger,
        private RequestLog $requests,
        private Responder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $request = $request
            ->withAttribute(RequestId::class, RequestId::from($request))
            ->withAttribute(TraceId::class, TraceId::from($request));
        $lines = $this->logger instanceof Logger ? $this->logger : null;
        $lines?->request(RequestLog::context($request));

        try {
            return $this->answer($request);
        } finally {
            $lines?->request([]);
        }
    }

    private function answer(ServerRequestInterface $request): ResponseInterface
    {
        $start = hrtime(true);
        $response = $this->responder->respond($request);
        $this->requests->write($request, $response, (hrtime(true) - $start) / 1e6);

        return $response;
    }
}

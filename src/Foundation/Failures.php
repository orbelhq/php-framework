<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Http\ProblemDetails;
use Orbel\Http\RequestId;
use Orbel\Log\ThrowableContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers an error with its problem document, and logs the one that the client did not cause.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Failures
{
    public function __construct(private Application $app) {}

    public function answer(Throwable $error, ServerRequestInterface $request): ResponseInterface
    {
        $error = Outage::of($error);

        if (ProblemDetails::status($error) >= 500) {
            $this->log($error, $request);
        }

        return ProblemDetails::fromThrowable($error, $this->app->isDebug);
    }

    /**
     * Its message is a value of the line, never the text whose placeholders are replaced: it can hold what a client
     * sent.
     */
    private function log(Throwable $error, ServerRequestInterface $request): void
    {
        $id = $request->getAttribute(RequestId::class);
        $this->app->container->make(LoggerInterface::class)->error('Request failed: {error}', [
            'error' => ThrowableContext::summary($error),
            'exception' => $error,
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
        ] + ($id instanceof RequestId ? ['request_id' => $id->value] : []));
    }
}

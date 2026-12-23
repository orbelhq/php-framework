<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Http\HttpException;
use Orbel\Http\ProblemDetails;
use Orbel\Http\RequestId;
use Orbel\Http\RequestLog;
use Orbel\Log\ThrowableContext;
use Orbel\Validation\ValidationException;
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
    private const string MUTE = "A 405 names the methods of its path: ->headers(['Allow' => 'GET']).";

    public function __construct(private LoggerInterface $logger, private Problems $problems, private bool $isDebug) {}

    public function answer(Throwable $error, ServerRequestInterface $request): ResponseInterface
    {
        $error = self::meant(Outage::of($this->problems->of($error)));

        if (ProblemDetails::status($error) >= 500) {
            $this->log($error, $request);
        }

        return ProblemDetails::fromThrowable($error, $this->isDebug, RequestId::instance($request));
    }

    /**
     * The error as HTTP answers it: a wrong input is a `422` with its fields, and a `405` without the `Allow` that it
     * requires (RFC 9110 §15.5.6) is a fault of the code.
     */
    private static function meant(Throwable $error): Throwable
    {
        $isMute = $error instanceof HttpException && $error->status === 405 && !$error->hasHeader('Allow');

        return match (true) {
            $error instanceof ValidationException => new HttpException(422, $error->getMessage())
                ->extensions(['errors' => $error->errors])
                ->causedBy($error),
            $isMute => new LogicException(self::MUTE, 0, $error),
            default => $error,
        };
    }

    /**
     * Its message is a value of the line, never the text whose placeholders are replaced: it can hold what a client
     * sent.
     */
    private function log(Throwable $error, ServerRequestInterface $request): void
    {
        $this->logger->error('Request failed: {error}', [
            'error' => ThrowableContext::summary($error),
            'exception' => $error,
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
        ] + RequestLog::context($request));
    }
}

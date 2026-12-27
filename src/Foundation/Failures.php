<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Http\HttpException;
use Orbel\Http\ProblemDetails;
use Orbel\Http\RequestPath;
use Orbel\Log\RequestId;
use Orbel\Log\ThrowableContext;
use Orbel\Validation\ValidationException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Throwable;

/**
 * Answers an error with its problem document, and logs the one that the client did not cause.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Failures
{
    private const string MUTE = "A 405 names the methods of its path: ->withHeaders(['Allow' => 'GET']).";

    public function __construct(private LoggerInterface $logger, private Problems $problems, private bool $isDebug) {}

    public function answer(Throwable $error, ServerRequestInterface $request): ResponseInterface
    {
        $met = self::meant($this->problems->of($error));
        $error = DatabaseFailure::of($met);

        if (ProblemDetails::status($error) >= 500) {
            $this->log(LogLevel::ERROR, $error, $request);
        } elseif ($error !== $met) {
            // The client reads no name of a constraint: only the log tells a fault of the code from a wrong request.
            $this->log(LogLevel::NOTICE, $met, $request);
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
            $error instanceof ValidationException => new HttpException(422, $error->getMessage(), $error)
                ->withExtensions(['errors' => $error->errors]),
            $isMute => new LogicException(self::MUTE, 0, $error),
            default => $error,
        };
    }

    /**
     * Its message is a value of the line, never the text whose placeholders are replaced: it can hold what a client
     * sent.
     */
    private function log(string $level, Throwable $error, ServerRequestInterface $request): void
    {
        $this->logger->log($level, 'Request failed: {error}', [
            'error' => ThrowableContext::summary($error),
            'exception' => $error,
            'method' => $request->getMethod(),
            'path' => RequestPath::of($request),
        ]);
    }
}

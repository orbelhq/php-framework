<?php

declare(strict_types=1);

namespace Orbel\Idempotency;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Leaves the transaction of a handler that answered a `5xx` without an exception, so that it is rolled back.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class FailedAnswerException extends RuntimeException
{
    public function __construct(public readonly ResponseInterface $response)
    {
        parent::__construct('The handler answered an error of the server.');
    }
}

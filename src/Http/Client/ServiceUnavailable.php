<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use RuntimeException;

/** The service did nothing, for sure: the same call can be sent again. */
final class ServiceUnavailable extends RuntimeException
{
    private const int SECONDS_BEFORE_ANOTHER_CALL = 30;

    /** @internal */
    public function __construct(
        string $message,
        public readonly ?HttpResponse $response = null,
        /** @internal */
        public readonly int $retryAfter = self::SECONDS_BEFORE_ANOTHER_CALL,
        /** @internal the core did not call the service, that has failed too many times (B24) */
        public readonly bool $isPaused = false,
    ) {
        parent::__construct($message);
    }
}

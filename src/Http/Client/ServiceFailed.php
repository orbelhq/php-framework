<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use RuntimeException;

/** The service refused, or nobody knows what it did. */
final class ServiceFailed extends RuntimeException
{
    /** @internal */
    public function __construct(
        string $message,
        public readonly ?HttpResponse $response = null,
        /** @internal another call would receive the same answer (B12, B40) */
        public readonly bool $isForGood = false,
    ) {
        parent::__construct($message);
    }
}

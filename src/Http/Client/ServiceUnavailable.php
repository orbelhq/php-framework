<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use RuntimeException;

/** The service did nothing, for sure: the same call can be sent again. */
final class ServiceUnavailable extends RuntimeException
{
    /** @internal */
    public function __construct(string $message, public readonly ?HttpResponse $response = null)
    {
        parent::__construct($message);
    }
}

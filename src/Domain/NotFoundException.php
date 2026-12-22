<?php

declare(strict_types=1);

namespace Orbel\Domain;

use RuntimeException;
use Throwable;

/**
 * What the request names does not exist: `throw new NotFoundException('Order 7 does not exist.')`. The client reads the
 * message, in a `404` problem document.
 */
final class NotFoundException extends RuntimeException
{
    public function __construct(string $detail, ?Throwable $previous = null)
    {
        parent::__construct($detail, 0, $previous);
    }
}

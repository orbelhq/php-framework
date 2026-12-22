<?php

declare(strict_types=1);

namespace Orbel\Domain;

use RuntimeException;
use Throwable;

/**
 * A business rule refuses the change: `throw new RefusedException('The order is already cancelled.')`. The client reads
 * the message, in a `409` problem document. A project extends it to name a refusal that its code catches.
 */
class RefusedException extends RuntimeException
{
    public function __construct(string $detail, ?Throwable $previous = null)
    {
        parent::__construct($detail, 0, $previous);
    }
}

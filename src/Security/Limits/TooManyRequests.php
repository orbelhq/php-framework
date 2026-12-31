<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use RuntimeException;

/**
 * What an action counts itself. The core answers 429 and writes it in the logs (O12).
 *
 * @internal
 */
final class TooManyRequests extends RuntimeException
{
    public function __construct(string $sentence, public readonly int $secondsLeft)
    {
        parent::__construct($sentence);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Persistence\Transaction;

use RuntimeException;

/** @internal */
final class StaleObject extends RuntimeException
{
    /** @param bool $isAnnounced whether the caller said which version it had read */
    public function __construct(string $message, public readonly bool $isAnnounced)
    {
        parent::__construct($message);
    }
}

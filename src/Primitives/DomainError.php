<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

use DomainException;

abstract class DomainError extends DomainException
{
    final public function __construct(public readonly string $reason, string $sentence)
    {
        parent::__construct($sentence);
    }

    /** @phpstan-assert false $isRefused */
    final public static function when(bool $isRefused, string $reason, string $sentence): void
    {
        if ($isRefused) {
            throw new static($reason, $sentence);
        }
    }
}

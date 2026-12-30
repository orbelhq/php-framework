<?php

declare(strict_types=1);

namespace Orbel\Domain\Error;

use Exception;
use Orbel\Domain\ShortName;
use Orbel\Domain\SnakeCase;

abstract class DomainError extends Exception
{
    final public function __construct(string $sentence = '')
    {
        parent::__construct($sentence === '' ? $this->message : $sentence);
    }

    /**
     * Throws this refusal when the condition is true.
     *
     * @phpstan-assert false $isRefused
     */
    final public static function when(bool $isRefused): void
    {
        if ($isRefused) {
            throw new static();
        }
    }

    /** The code that a caller receives: `OrderAlreadyShipped` is `order_already_shipped`. */
    final public function errorCode(): string
    {
        return SnakeCase::of(ShortName::of(static::class));
    }
}

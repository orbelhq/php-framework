<?php

declare(strict_types=1);

namespace Orbel\Domain\Error;

use Exception;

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
    public function errorCode(): string
    {
        $name = substr((string) strrchr('\\' . static::class, '\\'), 1);

        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $name));
    }
}

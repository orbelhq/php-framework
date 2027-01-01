<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Persistence\Mapping\ColumnName;
use RuntimeException;

/** `get()` throws it, and the caller receives a 404: a project does not write its own `OrderNotFound`. */
final class NotFound extends RuntimeException
{
    private function __construct(string $message, public readonly string $thing)
    {
        parent::__construct($message);
    }

    /**
     * @internal
     * @param class-string $class
     */
    public static function of(string $class): self
    {
        $thing = ColumnName::ofClass($class);

        return new self('This ' . str_replace('_', ' ', $thing) . ' does not exist.', $thing);
    }

    /** @internal */
    public function errorCode(): string
    {
        return "{$this->thing}_not_found";
    }
}

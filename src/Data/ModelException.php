<?php

declare(strict_types=1);

namespace Orbel\Data;

use InvalidArgumentException;
use Throwable;

/**
 * Raised when an array cannot build a model, or when a change gives a model another id.
 */
final class ModelException extends InvalidArgumentException
{
    public static function missing(string $class, string $field): self
    {
        return new self(sprintf('%s needs the field "%s".', $class, $field));
    }

    public static function invalid(string $class, Throwable $previous): self
    {
        return new self(sprintf('%s cannot be built: %s', $class, $previous->getMessage()), 0, $previous);
    }

    public static function idChanged(string $class): self
    {
        return new self(sprintf('%s cannot change its id: a change returns the model it received, changed.', $class));
    }
}

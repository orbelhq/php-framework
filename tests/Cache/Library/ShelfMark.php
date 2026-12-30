<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache\Library;

use Orbel\Domain\ValueObject;

/** It is built by its name only, and can be empty. */
final readonly class ShelfMark extends ValueObject
{
    private function __construct(public ?string $text) {}

    public static function none(): self
    {
        return new self(null);
    }
}

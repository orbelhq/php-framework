<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi\Shop;

use Orbel\Domain\ValueObject;

/** A value that holds itself. */
final readonly class Category extends ValueObject
{
    public function __construct(public string $name, public ?Category $parent = null) {}
}

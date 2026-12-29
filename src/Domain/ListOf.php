<?php

declare(strict_types=1);

namespace Orbel\Domain;

use Attribute;

/** PHP cannot write what a list holds: `#[ListOf(OrderLine::class)]`. */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final readonly class ListOf
{
    /** @param class-string $type */
    public function __construct(public string $type) {}
}

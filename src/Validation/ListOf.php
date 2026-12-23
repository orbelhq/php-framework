<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;

/**
 * The type of the elements of a list: `#[ListOf('string')]`, or the params of each one, `#[ListOf(OrderLine::class)]`.
 * PHP says only `array`. Bound a list that a client sends with {@see Max}.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class ListOf
{
    /**
     * @param string $type `string`, `int`, `float`, `bool`, or a class: params, a backed enum or `DateTimeImmutable`
     */
    public function __construct(public string $type) {}
}

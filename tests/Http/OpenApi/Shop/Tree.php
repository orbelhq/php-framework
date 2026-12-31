<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi\Shop;

use Orbel\Domain\ListOf;
use Orbel\Domain\ValueObject;

/** A value whose only field holds itself. */
final readonly class Tree extends ValueObject
{
    /** @param list<Tree> $branches */
    public function __construct(#[ListOf(Tree::class)] public array $branches) {}
}

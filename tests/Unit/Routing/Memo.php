<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

/**
 * A model whose resource cannot render without its text: the schema keeps the type of the full sample.
 */
final readonly class Memo
{
    public function __construct(public ?string $text = null) {}
}

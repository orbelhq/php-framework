<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Data\Model;

/**
 * A model whose resource cannot render without its text: the schema keeps the type of the full sample.
 */
#[Model]
final readonly class Memo
{
    public ?string $text;
}

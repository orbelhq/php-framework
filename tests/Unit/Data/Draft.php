<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Model;

/**
 * A model whose fields may change in place.
 */
#[Model]
final class Draft
{
    public int $id;

    public string $title;
}

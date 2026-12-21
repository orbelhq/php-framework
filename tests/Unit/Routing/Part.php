<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Data\Model;

/**
 * A model with a field that no sample can fill: its schema cannot be known.
 */
#[Model]
final readonly class Part
{
    public Gadget $gadget;
}

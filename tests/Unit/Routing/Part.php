<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

/**
 * A model with a field that no sample can fill: its schema cannot be known.
 */
final readonly class Part
{
    public function __construct(public Gadget $gadget) {}
}

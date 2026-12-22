<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Imports;

/**
 * A trait that a class uses: its `use` is no import.
 */
trait Stamped
{
    public function stamp(): string
    {
        return 'stamped';
    }
}

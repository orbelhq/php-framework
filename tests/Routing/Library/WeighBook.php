<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;
use Orbel\Decimal\Decimal;

final readonly class WeighBook
{
    public function run(Caller $caller): void
    {
        new Decimal('heavy');
    }
}

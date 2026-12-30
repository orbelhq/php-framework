<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery;

use Orbel\Application\Caller;

final readonly class ThrowBread
{
    public function run(Caller $caller, BreadId $breadId): void {}
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery;

use Orbel\Application\Caller;

final readonly class DateBread
{
    public function run(Caller $caller, string $scheduledFor): void {}
}

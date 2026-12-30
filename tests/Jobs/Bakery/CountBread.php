<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery;

use DateTimeImmutable;
use Orbel\Application\Caller;

final readonly class CountBread
{
    public function run(Caller $caller, DateTimeImmutable $scheduledFor): void {}
}

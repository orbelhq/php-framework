<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Testing\GivenClock;
use PHPUnit\Framework\TestCase;

final class GivenClockTest extends TestCase
{
    public function testGivesTheTimeInUtc(): void
    {
        $clock = new GivenClock(new MovableClock('2028-02-29 01:30:00 +03:00'));

        self::assertSame('2028-02-28 22:30:00 UTC', $clock->now()->format('Y-m-d H:i:s T'));
    }
}

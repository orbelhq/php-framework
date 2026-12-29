<?php

declare(strict_types=1);

namespace Orbel\Tests\Clock;

use Orbel\Clock\SystemClock;
use PHPUnit\Framework\TestCase;

final class SystemClockTest extends TestCase
{
    public function testGivesTheTimeOfNowInUtc(): void
    {
        $before = time();

        $now = new SystemClock()->now();

        self::assertSame('UTC', $now->getTimezone()->getName());
        self::assertGreaterThanOrEqual($before, $now->getTimestamp());
        self::assertLessThanOrEqual(time(), $now->getTimestamp());
    }
}

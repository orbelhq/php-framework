<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use Orbel\Jobs\Scheduling\WallClock;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WallClockTest extends TestCase
{
    #[TestWith(['Asia/Tokyo', '2026-10-25T01:00:00Z', '2026-10-25T10:00:00'], 'a clock that never changes')]
    #[TestWith(['Europe/Paris', '2026-10-25T00:59:59Z', '2026-10-25T02:59:59'], 'just before it goes back')]
    #[TestWith(['Europe/Paris', '2026-10-25T01:30:00Z', '2026-10-25T02:59:59'], 'after it went back')]
    #[TestWith(['Europe/Paris', '2026-10-25T02:00:00Z', '2026-10-25T03:00:00'], 'when it shows a new hour')]
    #[TestWith(['Africa/Cairo', '2024-04-25T21:59:59Z', '2024-04-25T23:59:59'], 'just before it jumps')]
    #[TestWith(['Africa/Cairo', '2023-04-27T22:00:00Z', '2023-04-28T01:00:00'], 'the second when it jumps')]
    public function testKeepsTheLatestHourThatItShowed(string $zone, string $now, string $shown): void
    {
        $latest = new WallClock(new DateTimeZone($zone))->latest(new DateTimeImmutable($now));

        self::assertSame($shown, $latest->format('Y-m-d\TH:i:s'));
    }

    #[TestWith(['America/New_York', '2026-11-01T01:30:00', '2026-11-01T05:30:00'], 'an hour that comes twice')]
    #[TestWith(['Europe/Paris', '2026-10-25T02:30:00', '2026-10-25T00:30:00'], 'the same in Paris')]
    #[TestWith(['Australia/Lord_Howe', '2026-10-04T02:15:00', '2026-10-03T15:30:00'], 'a jump of thirty minutes')]
    #[TestWith(['Pacific/Apia', '2011-12-30T12:00:00', '2011-12-30T10:00:00'], 'a day that does not exist')]
    public function testFindsTheMomentOfAnHour(string $zone, string $shown, string $instant): void
    {
        $found = new WallClock(new DateTimeZone($zone))->instantOf(new DateTimeImmutable("{$shown}Z"));

        self::assertSame($instant, $found->format('Y-m-d\TH:i:s'));
    }
}

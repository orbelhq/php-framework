<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use DateTimeImmutable;
use Orbel\Jobs\Scheduling\DecidingVersion;
use PHPUnit\Framework\TestCase;

final class DecidingVersionTest extends TestCase
{
    public function testDecidesWhenItStarts(): void
    {
        $version = new DecidingVersion();

        $version->seesOtherTimes('CountBread', self::after(0));

        self::assertTrue($version->decides('CountBread'));
    }

    public function testLeavesTheTimesOfAnotherForFiveMinutes(): void
    {
        $version = self::replaced();

        $version->seesOtherTimes('CountBread', self::after(299));

        self::assertFalse($version->decides('CountBread'));
    }

    public function testDecidesAgainAfterFiveMinutes(): void
    {
        $version = self::replaced();

        $version->seesOtherTimes('CountBread', self::after(300));

        self::assertTrue($version->decides('CountBread'));
    }

    public function testCountsFiveMinutesAgainWhenItsTimesCameBack(): void
    {
        $version = self::replaced();
        $version->seesItsTimes('CountBread');

        $version->seesOtherTimes('CountBread', self::after(400));

        self::assertFalse($version->decides('CountBread'));
    }

    public function testLeavesOnlyTheScheduleThatAnotherDecides(): void
    {
        $version = self::replaced();

        $version->seesOtherTimes('CleanOven', self::after(0));

        self::assertTrue($version->decides('CleanOven'));
    }

    private static function replaced(): DecidingVersion
    {
        $version = new DecidingVersion();
        $version->seesItsTimes('CountBread');
        $version->seesOtherTimes('CountBread', self::after(0));

        return $version;
    }

    private static function after(int $seconds): DateTimeImmutable
    {
        return new DateTimeImmutable("2027-01-01 10:00:00 +{$seconds} seconds");
    }
}

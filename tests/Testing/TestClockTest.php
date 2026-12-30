<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use InvalidArgumentException;
use Orbel\Testing\TestClock;
use PHPUnit\Framework\TestCase;

final class TestClockTest extends TestCase
{
    public function testStaysAtTheSameTime(): void
    {
        self::assertSame('Monday 2030-01-07 12:00:00 UTC', new TestClock()->now()->format('l Y-m-d H:i:s T'));
    }

    public function testMovesWhenTheTestAsks(): void
    {
        $clock = new TestClock();

        $clock->advance('24 hours');
        $clock->advance('30 seconds');

        self::assertSame('2030-01-08 12:00:30', $clock->now()->format('Y-m-d H:i:s'));
    }

    public function testRefusesWhatIsNotADuration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"tomorrow" is not a duration. Write it as 30 seconds');

        new TestClock()->advance('tomorrow');
    }
}

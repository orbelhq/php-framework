<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CallTimeTest extends TestCase
{
    public function testStopsACallAfterTenSeconds(): void
    {
        self::assertEqualsWithDelta(10, self::secondsLeft(new CallTime()), 0.1);
    }

    #[TestDox('Stops a call after $expected s when the request has $requestSeconds s and its route gives $callSeconds')]
    #[TestWith([30, null, 10])]
    #[TestWith([40, 40, 39])]
    #[TestWith([12, 12, 11])]
    #[TestWith([5, 5, 4])]
    public function testStopsACallBeforeTheEndOfTheRequest(int $requestSeconds, ?int $callSeconds, int $expected): void
    {
        $time = new CallTime();

        $left = $time->during($requestSeconds, $callSeconds, static fn(): float => self::secondsLeft($time));

        self::assertEqualsWithDelta($expected, $left, 0.1);
    }

    #[TestWith([120, 60, 59], 'less than the job has')]
    #[TestWith([30, 60, 29], 'more than the job has')]
    public function testGivesTheTimeThatACallAsks(int $jobSeconds, int $asked, int $expected): void
    {
        $time = new CallTime();

        $left = $time->during($jobSeconds, null, static fn(): float => ($time->end($asked) - hrtime(true)) / 1e9);

        self::assertEqualsWithDelta($expected, $left, 1);
    }

    #[TestWith([40], 'a longer time')]
    #[TestWith([5], 'a shorter time')]
    public function testGivesTheUsualTimeBackAfterAnError(int $seconds): void
    {
        $time = new CallTime();

        $fail = static fn(): mixed => throw new ServiceFailed('cut');

        Answers::failureOf(static fn(): mixed => $time->during($seconds, $seconds, $fail));

        self::assertEqualsWithDelta(10, self::secondsLeft($time), 0.1);
    }

    public function testSaysThatNoTimeIsLeft(): void
    {
        $time = new CallTime();

        $this->expectException(ServiceUnavailable::class);
        $this->expectExceptionMessage('Give more to the route or the background work, with ->timeout(…)');

        $time->during(1, 1, $time->end(...));
    }

    private static function secondsLeft(CallTime $time): float
    {
        return ($time->end() - hrtime(true)) / 1e9;
    }
}

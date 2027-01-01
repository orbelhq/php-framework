<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use Orbel\Security\Limits\ConcurrencyLimit;
use Orbel\Security\Limits\ConcurrencyLimitReached;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConcurrencyLimitTest extends TestCase
{
    public function testGivesWhatTheWorkGives(): void
    {
        self::assertSame(3, self::limit()->run(static fn(): int => 3));
    }

    public function testRefusesOneMoreThanItsPlaces(): void
    {
        $limit = self::limit();
        $this->expectException(ConcurrencyLimitReached::class);

        $limit->run(static fn(): mixed => $limit->run(static fn(): mixed => $limit->run(static fn(): int => 3)));
    }

    public function testGivesThePlaceBackWhenTheWorkFails(): void
    {
        $limit = self::limit();

        foreach (range(1, 3) as $time) {
            try {
                $limit->run(static fn(): never => throw new RuntimeException("Failure {$time}"));
            } catch (RuntimeException $failure) {
                self::assertSame("Failure {$time}", $failure->getMessage());
            }
        }
    }

    public function testGivesThePlaceBackWhileAProgramThatTheWorkStartedStillRuns(): void
    {
        $limit = new ConcurrencyLimit('started', places: 1, seconds: 0.05);
        $program = $limit->run(static fn(): mixed => proc_open(['sleep', '5'], [], $pipes));
        self::assertIsResource($program);

        self::assertSame(3, $limit->run(static fn(): int => 3));

        proc_terminate($program);
    }

    private static function limit(): ConcurrencyLimit
    {
        return new ConcurrencyLimit('test', places: 2, seconds: 0.05);
    }
}

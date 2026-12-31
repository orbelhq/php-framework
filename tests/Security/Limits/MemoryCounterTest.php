<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use APCUIterator;
use Orbel\Security\Limits\Limit;
use Orbel\Security\Limits\MemoryCounter;
use Orbel\Security\Limits\Servers;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\TestCase;

final class MemoryCounterTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    public function testCountsEachCallerApart(): void
    {
        $now = new MovingClock()->now();
        $limit = Limit::perMinute(3);

        self::counter()->count($limit, 'ada', $now);
        $second = self::counter()->count($limit, 'ada', $now);
        $other = self::counter()->count($limit, 'tom', $now);

        self::assertSame([1, 2], [$second->remaining(), $other->remaining()]);
    }

    public function testKeepsNothingAfterTheMinute(): void
    {
        $clock = new MovingClock();
        $clock->advance('45 seconds');
        self::counter()->count(Limit::perMinute(3), 'ada', $clock->now());

        $entries = iterator_to_array(new APCUIterator('/:ada$/', APC_ITER_TTL), preserve_keys: false);

        self::assertSame([['ttl' => 15]], $entries);
    }

    public function testStartsAgainEachMinute(): void
    {
        $clock = new MovingClock();
        $limit = Limit::perMinute(3);
        $clock->advance('59 seconds');
        $last = self::counter()->count($limit, 'ada', $clock->now());
        $clock->advance('1 second');
        $next = self::counter()->count($limit, 'ada', $clock->now());

        self::assertSame([1, 60], [$last->secondsLeft, $next->secondsLeft]);
        self::assertSame([2, 2], [$last->remaining(), $next->remaining()]);
    }

    private static function counter(): MemoryCounter
    {
        return new MemoryCounter(new Servers(TestDatabase::withCrates('sqlite:')->transaction));
    }
}

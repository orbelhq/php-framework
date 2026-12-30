<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use APCUIterator;
use Orbel\Security\Limit;
use Orbel\Security\MemoryCounter;
use Orbel\Tests\Clock\MovingClock;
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

        new MemoryCounter()->count($limit, 'ada', $now);
        $second = new MemoryCounter()->count($limit, 'ada', $now);
        $other = new MemoryCounter()->count($limit, 'tom', $now);

        self::assertSame([1, 2], [$second->remaining(), $other->remaining()]);
    }

    public function testKeepsNothingAfterTheMinute(): void
    {
        $clock = new MovingClock();
        $clock->advance('45 seconds');
        new MemoryCounter()->count(Limit::perMinute(3), 'ada', $clock->now());

        $entries = iterator_to_array(new APCUIterator(format: APC_ITER_TTL), preserve_keys: false);

        self::assertSame([['ttl' => 15]], $entries);
    }

    public function testStartsAgainEachMinute(): void
    {
        $clock = new MovingClock();
        $limit = Limit::perMinute(3);
        $clock->advance('59 seconds');
        $last = new MemoryCounter()->count($limit, 'ada', $clock->now());
        $clock->advance('1 second');
        $next = new MemoryCounter()->count($limit, 'ada', $clock->now());

        self::assertSame([1, 60], [$last->secondsLeft, $next->secondsLeft]);
        self::assertSame([2, 2], [$last->remaining(), $next->remaining()]);
    }
}

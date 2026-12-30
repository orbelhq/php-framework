<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery;

use InvalidArgumentException;
use Orbel\Config\CoreSettings;
use Orbel\Discovery\ProjectStores;
use Orbel\Security\Limit;
use Orbel\Tests\Cache\TestRedis;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class ProjectStoresTest extends TestCase
{
    public function testTakesTheLocksInRedis(): void
    {
        $redis = TestRedis::empty();

        self::stores(['LOCK_STORE' => 'redis', 'REDIS_URL' => $redis->url])->locks->take('import', 'first', 60);

        self::assertSame(['lock:import'], array_keys($redis->lives()));
    }

    public function testCountsEveryRequestInRedis(): void
    {
        $redis = TestRedis::empty();
        $counters = self::stores(['RATE_LIMIT_STORE' => 'redis', 'REDIS_URL' => $redis->url])->counters;

        $counters->default->count(Limit::perMinute(600), 'ada', new MovingClock()->now());
        $counters->routes->count(Limit::read('3 per hour', [Limit::CALLER]), 'ada', new MovingClock()->now());

        self::assertCount(2, $redis->lives());
    }

    public function testSendsNothingToRedisWhenOnlyItsAddressIsGiven(): void
    {
        $redis = TestRedis::empty();
        $stores = self::stores(['REDIS_URL' => $redis->url]);

        $stores->locks->take('import', 'first', 60);
        $stores->counters->default->count(Limit::perMinute(600), 'ada', new MovingClock()->now());

        self::assertSame([], $redis->lives());
    }

    public function testRefusesAWrongAddress(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('REDIS_URL is written as');

        self::stores(['REDIS_URL' => 'cache:6379']);
    }

    /** @param array<string, string> $values */
    private static function stores(array $values): ProjectStores
    {
        return new ProjectStores(new CoreSettings($values), TestDatabase::withCrates('sqlite:')->transaction);
    }
}

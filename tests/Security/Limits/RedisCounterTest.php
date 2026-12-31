<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use Orbel\Redis\RedisClient;
use Orbel\Security\Limits\Limit;
use Orbel\Security\Limits\RedisCounter;
use Orbel\Security\Limits\SqlCounter;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use PHPUnit\Framework\TestCase;

final class RedisCounterTest extends TestCase
{
    public function testCountsForAllTheServersTogether(): void
    {
        $redis = TestRedis::empty();

        self::remaining($redis->client(), 'ada');

        self::assertSame(1, self::remaining($redis->client(), 'ada'));
    }

    public function testCountsEachCallerApart(): void
    {
        $client = TestRedis::empty()->client();
        self::remaining($client, 'ada');

        self::assertSame(2, self::remaining($client, 'tom'));
    }

    public function testCountsEachLimitApart(): void
    {
        $client = TestRedis::empty()->client();
        self::remaining($client, 'ada');
        $now = new MovingClock()->now();

        $quota = self::counter($client)->count(Limit::perMinute(5), 'ada', $now);

        self::assertSame(4, $quota->remaining());
    }

    public function testEndsWithTheTimeOfTheFirstRequest(): void
    {
        $redis = TestRedis::empty();
        $client = $redis->client();
        self::remaining($client, 'ada');
        $name = array_key_first($redis->lives()) ?? self::fail('Nothing is counted.');
        $redis->server->expire($name, 1_800);

        $quota = self::counter($client)->count(self::limit(), 'ada', new MovingClock()->now());

        self::assertEqualsWithDelta(1_800, $quota->secondsLeft, 1);
        self::assertEqualsWithDelta(1_800, $redis->lives()[$name] ?? 0, 1);
    }

    public function testStoresNothingThatTheCallerSent(): void
    {
        $redis = TestRedis::empty();
        self::remaining($redis->client(), '+33612345678');

        $names = implode('', array_keys($redis->lives()));

        self::assertMatchesRegularExpression('/\Alimit:[0-9a-f]{64}\z/', $names);
    }

    public function testGoesOnElsewhereWhenRedisIsSilent(): void
    {
        $counter = self::counter(TestRedis::closed());
        $now = new MovingClock()->now();
        $counter->count(self::limit(), 'ada', $now);

        self::assertSame(1, $counter->count(self::limit(), 'ada', $now)->remaining());
    }

    public function testGoesOnElsewhereWhenRedisIsFull(): void
    {
        $redis = TestRedis::empty();
        $redis->isFull();

        $remaining = self::remaining($redis->client(), 'ada');
        $redis->hasRoom();

        self::assertSame([2, []], [$remaining, $redis->lives()]);
    }

    private static function remaining(RedisClient $client, string $caller): int
    {
        return self::counter($client)->count(self::limit(), $caller, new MovingClock()->now())->remaining();
    }

    private static function counter(RedisClient $client): RedisCounter
    {
        return new RedisCounter($client, new SqlCounter(TestDatabase::withCrates('sqlite:')->transaction));
    }

    private static function limit(): Limit
    {
        return Limit::read('3 per hour', [Limit::CALLER]);
    }
}

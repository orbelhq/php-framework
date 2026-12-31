<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Orbel\Cache\RedisStore;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Redis\TestRedis;
use PHPUnit\Framework\TestCase;

final class RedisStoreTest extends TestCase
{
    public function testKeepsNothingWhileRedisIsDown(): void
    {
        $logs = Reader::ofTheLogs();
        $store = new RedisStore(TestRedis::closed());

        $store->write('title', 'Emma', 60);

        self::assertNull($store->read('title'));
        self::assertNull($store->takeTurn('title', 60));
        self::assertContains('redis.failed', array_column($logs->lines(), 'event.name'));
    }
}

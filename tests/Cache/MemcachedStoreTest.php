<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\TestCase;

final class MemcachedStoreTest extends TestCase
{
    public function testSaysThatAValueIsTooLargeAndGoesOn(): void
    {
        $store = TestMemcached::empty();
        $logs = Reader::ofTheLogs();

        $store->write('large', random_bytes(2_000_000), 60);
        $store->write('small', 'text', 60);

        self::assertSame(['cache.failed'], array_column($logs->lines(), 'event.name'));
        self::assertSame([null, 'text'], [$store->read('large'), $store->read('small')]);
    }

    public function testWaitsOneSecondOnceForASilentServer(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        $address = $silent === false ? '' : stream_socket_get_name($silent, remote: false);
        $store = TestMemcached::at("memcached://{$address}");
        $logs = Reader::ofTheLogs();
        $start = hrtime(true);

        $answers = [$store->read('best-sellers'), $store->takeTurn('best-sellers', 1)];
        $store->write('best-sellers', 'text', 60);
        $store->remove('best-sellers');

        self::assertSame([null, null], $answers);
        self::assertLessThan(1.5, (hrtime(true) - $start) / 1e9);
        self::assertSame(['cache.failed'], array_column($logs->lines(), 'event.name'));
    }

    public function testStillRemovesWhenThereIsNoPlaceLeft(): void
    {
        $address = Service::closed();
        $server = FullMemcached::at($address);
        $store = TestMemcached::at("memcached://{$address}");
        $logs = Reader::ofTheLogs();

        $store->write('best-sellers', 'text', 60);
        $store->remove('best-sellers');

        self::assertSame('removed', $server->didNext());
        self::assertSame(['cache.failed'], array_column($logs->lines(), 'event.name'));
    }

    public function testUsesAgainAServerThatCameBack(): void
    {
        $address = Service::closed();
        $store = TestMemcached::at("memcached://{$address}");
        self::assertNull($store->read('best-sellers'));
        $server = FullMemcached::at($address);

        sleep(6);
        $store->remove('best-sellers');

        self::assertSame('removed', $server->didNext());
    }
}

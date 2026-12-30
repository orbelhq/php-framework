<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Memcached;
use Orbel\Cache\MemcachedStore;
use Orbel\Cache\MemcachedUrl;

/** The real Memcached of the tests, which `MEMCACHED_URL` names. */
final class TestMemcached
{
    public static function empty(): MemcachedStore
    {
        $url = (string) getenv('MEMCACHED_URL');
        $parts = MemcachedUrl::of($url);
        $server = new Memcached();
        $server->addServer($parts->host, $parts->port);
        $server->flush();

        return self::at($url);
    }

    public static function at(string $url): MemcachedStore
    {
        apcu_clear_cache();

        return new MemcachedStore(MemcachedUrl::of($url));
    }
}

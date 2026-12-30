<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use InvalidArgumentException;
use Orbel\Cache\MemcachedUrl;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MemcachedUrlTest extends TestCase
{
    #[TestWith(['memcached://cache', 'cache', 11_211])]
    #[TestWith(['memcached://127.0.0.1:11212', '127.0.0.1', 11_212])]
    #[TestWith(['memcached://[::1]:11212', '::1', 11_212])]
    public function testReadsAnAddress(string $url, string $host, int $port): void
    {
        $address = MemcachedUrl::of($url);

        self::assertSame([$host, $port], [$address->host, $address->port]);
    }

    #[TestWith(['cache:11211'])]
    #[TestWith(['redis://cache:6379'])]
    #[TestWith(['memcached://'])]
    #[TestWith(['memcached://user:secret@cache'])]
    #[TestWith(['memcached://cache/1'])]
    #[TestWith(['memcached://cache:99999'])]
    public function testRefusesAnotherAddress(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('MEMCACHED_URL is written as memcached://host:11211 (R7).');

        MemcachedUrl::of($url);
    }
}

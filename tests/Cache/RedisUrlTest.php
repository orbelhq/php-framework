<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use InvalidArgumentException;
use Orbel\Cache\RedisUrl;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RedisUrlTest extends TestCase
{
    #[TestWith(['redis://cache', 'cache', 6_379], 'a host')]
    #[TestWith(['redis://cache:6380/2', 'cache', 6_380], 'a port')]
    #[TestWith(['rediss://cache', 'tls://cache', 6_379], 'an encrypted connection')]
    public function testReadsWhereRedisIs(string $url, string $host, int $port): void
    {
        $read = RedisUrl::of($url);

        self::assertSame([$host, $port], [$read->host, $read->port]);
    }

    #[TestWith(['redis://cache', null, ''], 'nobody')]
    #[TestWith(['redis://:p%40ss@cache', null, 'p@ss'], 'a password')]
    #[TestWith(['redis://ann:secret@cache', 'ann', 'secret'], 'a user')]
    public function testReadsWhoSignsIn(string $url, ?string $user, string $password): void
    {
        $read = RedisUrl::of($url);

        self::assertSame([$user, $password], [$read->user, $read->password]);
    }

    #[TestWith(['redis://cache', 0])]
    #[TestWith(['redis://cache/2', 2])]
    public function testReadsTheDatabase(string $url, int $database): void
    {
        self::assertSame($database, RedisUrl::of($url)->database);
    }

    #[TestDox('Refuses $url')]
    #[TestWith(['cache:6379'])]
    #[TestWith(['http://cache'])]
    #[TestWith(['redis://'])]
    #[TestWith(['redis://cache:99999'])]
    #[TestWith(['redis://cache/shop'])]
    #[TestWith(['redis://secret@cache'])]
    #[TestWith(['redis://ann:secret@cache?timeout=5'])]
    public function testRefusesAnotherForm(string $url): void
    {
        try {
            RedisUrl::of($url);
            self::fail("{$url} is accepted.");
        } catch (InvalidArgumentException $refusal) {
            self::assertStringContainsString('REDIS_URL', $refusal->getMessage());
            self::assertStringNotContainsString('secret', $refusal->getMessage());
        }
    }
}

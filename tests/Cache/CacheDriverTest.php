<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Closure;
use Orbel\Cache\CacheDriver;
use Orbel\Cache\DatabaseStore;
use Orbel\Cache\ProjectStore;
use Orbel\Cache\RedisStore;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What each place of the cache does, whatever the project chose. */
final class CacheDriverTest extends TestCase
{
    /** @return iterable<string, array{Closure(): CacheDriver}> */
    public static function drivers(): iterable
    {
        yield 'Redis' => [static fn(): CacheDriver => new RedisStore(TestRedis::empty()->client())];
        yield 'Memcached' => [TestMemcached::empty(...)];
        yield 'a driver of the project' => [static function (): CacheDriver {
            apcu_clear_cache();

            return new ProjectStore(new ProjectCache());
        }];

        foreach (TestDatabase::servers() as $name => [$server]) {
            yield "the database {$name}" => [static function () use ($server): CacheDriver {
                $base = TestDatabase::withCrates($server);

                return new DatabaseStore($base->connection, $base->transaction);
            }];
        }
    }

    /** @param Closure(): CacheDriver $open */
    #[DataProvider('drivers')]
    public function testGivesTheLastTextBack(Closure $open): void
    {
        $driver = $open();
        $long = str_repeat('é', 100_000);

        self::assertNull($driver->read('best-sellers'));
        $driver->write('best-sellers', 'first', 60);
        $driver->write('best-sellers', $long, 60);

        self::assertSame($long, $driver->read('best-sellers'));
        self::assertNull($driver->read('others'));
    }

    /** @param Closure(): CacheDriver $open */
    #[DataProvider('drivers')]
    public function testForgetsWhatEndedAndWhatIsRemoved(Closure $open): void
    {
        $driver = $open();
        $driver->write('brief', 'text', 1);
        $driver->write('removed', 'text', 60);
        $driver->write('long', 'text', 40 * 86_400);

        $driver->remove('removed');
        usleep(2_100_000);

        self::assertSame([null, null, 'text'], array_map($driver->read(...), ['brief', 'removed', 'long']));
    }

    /** @param Closure(): CacheDriver $open */
    #[DataProvider('drivers')]
    public function testGivesATurnToOneRequestAtATime(Closure $open): void
    {
        $driver = $open();

        self::assertTrue($driver->takeTurn('best-sellers', 1));
        self::assertFalse($driver->takeTurn('best-sellers', 1));
        self::assertTrue($driver->takeTurn('others', 60));

        $driver->endTurn('others');
        self::assertTrue($driver->takeTurn('others', 60));
        self::assertNull($driver->read('best-sellers'));
    }

    /**
     * The request that had it died.
     *
     * @param Closure(): CacheDriver $open
     */
    #[DataProvider('drivers')]
    public function testGivesATurnThatNobodyEnded(Closure $open): void
    {
        $driver = $open();
        $driver->takeTurn('best-sellers', 1);

        usleep(2_100_000);

        self::assertTrue($driver->takeTurn('best-sellers', 1));
    }
}

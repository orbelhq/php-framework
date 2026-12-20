<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use DateInterval;
use Orbel\Cache\Cache;
use Orbel\Cache\InvalidKeyException;
use Orbel\Foundation\Application;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;

final class CacheTest extends TestCase
{
    private string $directory;

    private Cache $cache;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-cache-' . bin2hex(random_bytes(4));
        $this->cache = new Cache($this->directory);
    }

    protected function tearDown(): void
    {
        $this->cache->clear();

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testStoresAndReadsValues(): void
    {
        self::assertTrue($this->cache->set('users.1', ['name' => 'Ada']));
        self::assertSame(['name' => 'Ada'], $this->cache->get('users.1'));
        self::assertTrue($this->cache->has('users.1'));
        self::assertSame('none', $this->cache->get('users.2', 'none'));
    }

    public function testStoresNullAndFalse(): void
    {
        $this->cache->set('nothing', null);
        $this->cache->set('no', false);

        self::assertTrue($this->cache->has('nothing'));
        self::assertFalse($this->cache->get('no', true));
    }

    public function testExpiredValuesAreGone(): void
    {
        $this->cache->set('past', 'value', -1);
        $this->cache->set('zero', 'value', new DateInterval('PT0S'));
        $this->cache->set('later', 'value', 60);

        self::assertFalse($this->cache->has('past'));
        self::assertFalse($this->cache->has('zero'));
        self::assertSame('value', $this->cache->get('later'));
    }

    public function testPruneDeletesOnlyExpiredAndDamagedEntries(): void
    {
        $this->cache->set('later', 'value', 60);
        $this->cache->set('forever', 'value');
        $expired = sprintf('%s/%s.cache', $this->directory, hash('xxh128', 'expired'));
        $damaged = $this->directory . '/damaged.cache';
        file_put_contents($expired, serialize([time() - 1, 'value']));
        file_put_contents($damaged, 'not serialized');

        $this->cache->prune();

        self::assertFileDoesNotExist($expired);
        self::assertFileDoesNotExist($damaged);
        self::assertSame('value', $this->cache->get('later'));
        self::assertSame('value', $this->cache->get('forever'));
    }

    public function testReadingAnExpiredEntryDeletesItsFile(): void
    {
        $expired = sprintf('%s/%s.cache', $this->directory, hash('xxh128', 'expired'));
        mkdir($this->directory);
        file_put_contents($expired, serialize([time() - 1, 'value']));

        self::assertNull($this->cache->get('expired'));
        self::assertFileDoesNotExist($expired);
    }

    #[RunInSeparateProcess]
    public function testOneWriteInAThousandPrunesTheCache(): void
    {
        require dirname(__DIR__, 2) . '/Fixtures/Overrides/random.php';
        $expired = sprintf('%s/%s.cache', $this->directory, hash('xxh128', 'expired'));
        mkdir($this->directory);
        file_put_contents($expired, serialize([time() - 1, 'value']));

        $this->cache->set('new', 'value');

        self::assertFileDoesNotExist($expired);
        self::assertSame('value', $this->cache->get('new'));
    }

    public function testRememberComputesOnlyOnce(): void
    {
        self::assertSame(1, $this->cache->remember('count', 60, static fn(): int => 1));
        self::assertSame(1, $this->cache->remember('count', 60, static fn(): int => 2));
    }

    public function testDeletesAndClears(): void
    {
        $this->cache->setMultiple(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->cache->delete('a');
        $this->cache->deleteMultiple(['b']);

        self::assertSame(['a' => null, 'b' => null, 'c' => 3], $this->cache->getMultiple(['a', 'b', 'c']));

        $this->cache->clear();

        self::assertFalse($this->cache->has('c'));
    }

    public function testRejectsReservedCharacters(): void
    {
        $this->expectException(InvalidKeyException::class);

        $this->cache->get('users:1');
    }

    public function testTheApplicationProvidesOneCacheInTheStorageFolder(): void
    {
        $container = Application::create(sys_get_temp_dir() . '/orbel-no-project')->container();

        self::assertSame($container->get(Cache::class), $container->get(CacheInterface::class));
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use DateInterval;
use Generator;
use Orbel\Cache\Cache;
use Orbel\Cache\Entry;
use Orbel\Cache\Expiring;
use Orbel\Cache\InvalidKeyException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;

final class CacheTest extends TestCase
{
    private string $directory;

    private Cache $cache;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-cache-' . bin2hex(random_bytes(4));
        $this->cache = new Cache($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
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
        $spoiled = $this->spoiledFiles();

        self::assertTrue($this->cache->prune());

        self::assertSame([], array_filter($spoiled, file_exists(...)));
        self::assertSame('value', $this->cache->get('later'));
        self::assertSame('value', $this->cache->get('forever'));
    }

    public function testReadingAnExpiredEntryDeletesItsFile(): void
    {
        $expired = $this->put('expired', new Entry('expired', new Expiring('value', time() - 1))->encode());

        self::assertNull($this->cache->get('expired'));
        self::assertFileDoesNotExist($expired);
    }

    public function testFilesAndTheFolderAreReadableByTheirOwnerOnly(): void
    {
        $umask = umask(0o022);

        try {
            $this->cache->set('session.1', ['user' => 1]);
        } finally {
            umask($umask);
        }

        $file = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'session.1'));

        self::assertSame(0o700, fileperms($this->directory) & 0o777);
        self::assertSame(0o600, fileperms($file) & 0o777);
    }

    public function testAnEntryOfAnotherKeyOrOfAnOlderVersionIsAMiss(): void
    {
        $file = $this->put('users.1', new Entry('users.2', new Expiring('stolen', 0))->encode());

        self::assertSame('none', $this->cache->get('users.1', 'none'));
        self::assertFileDoesNotExist($file);

        $older = sprintf('%s/%s.cache', $this->directory, hash('xxh128', 'users.1'));
        file_put_contents($older, serialize([0, 'value']));
        $this->cache->prune();

        self::assertFileDoesNotExist($older);
    }

    public function testIncrementCountsUnderALock(): void
    {
        self::assertSame(1, $this->cache->increment('hits', 60));
        self::assertSame(2, $this->cache->increment('hits', 60));

        $lock = sprintf('%s/%s.lock', $this->directory, substr(hash('sha256', 'hits'), 0, 2));
        self::assertSame(0o600, fileperms($lock) & 0o777);
    }

    public function testIncrementStartsAgainFromAValueThatIsNoNumber(): void
    {
        $this->cache->set('text', 'not a number');

        self::assertSame(1, $this->cache->increment('text', 60));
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

    public function testSetMultipleStoresEveryValueAndRefusesAKeyThatIsNoStringOrInteger(): void
    {
        self::assertTrue($this->cache->setMultiple(['a' => 1, 'b' => 2, 'c' => 3]));
        self::assertFalse($this->cache->setMultiple(self::pair(1.5, 'value')));
        self::assertFalse($this->cache->has('1.5'));
    }

    public function testEachWriteAndDeleteReportsItsSuccess(): void
    {
        self::assertTrue($this->cache->setMultiple(['a' => 1, 5 => 'five']));
        self::assertSame('five', $this->cache->get('5'));
        self::assertTrue($this->cache->delete('a'));
        self::assertTrue($this->cache->delete('missing'));
        self::assertTrue($this->cache->deleteMultiple(['5', 'missing']));
        self::assertTrue($this->cache->clear());
    }

    public function testANullOrPastTimeToLiveDeletesTheKey(): void
    {
        $this->cache->set('a', 1);
        $this->cache->set('b', 1);

        self::assertTrue($this->cache->set('a', 2, 0));
        self::assertTrue($this->cache->set('b', 2, -5));
        self::assertSame(['a' => null, 'b' => null], $this->cache->getMultiple(['a', 'b']));
    }

    public function testAnEntryExpiresAtItsSecond(): void
    {
        $this->put('now', new Entry('now', new Expiring('value', time()))->encode());
        $this->put('later', new Entry('later', new Expiring('value', time() + 60))->encode());

        self::assertSame('none', $this->cache->get('now', 'none'));
        self::assertSame('value', $this->cache->get('later', 'none'));
    }

    public function testRejectsReservedCharacters(): void
    {
        $this->expectException(InvalidKeyException::class);

        $this->cache->get('users:1');
    }

    public function testTheApplicationProvidesOneCacheInTheStorageFolder(): void
    {
        $container = Application::create(sys_get_temp_dir() . '/orbel-no-project')->container;

        self::assertSame($container->get(Cache::class), $container->get(CacheInterface::class));
    }

    /**
     * Writes the file of a key, as the cache names it, and returns its path.
     */
    private function put(string $key, string $contents): string
    {
        $file = sprintf('%s/%s.cache', $this->directory, hash('sha256', $key));
        Folders::create($this->directory, Folders::PRIVATE_FOLDER);
        Files::write($file, $contents);

        return $file;
    }

    /**
     * Writes an expired entry, a damaged file and an entry of an older format, and returns their paths.
     *
     * @return list<string>
     */
    private function spoiledFiles(): array
    {
        $damaged = $this->directory . '/damaged.cache';
        file_put_contents($damaged, 'not serialized');
        $stale = $this->directory . '/0-stale.cache';
        file_put_contents($stale, hash('xxh128', EntryTest::UNSERIALIZABLE) . EntryTest::UNSERIALIZABLE);

        $expired = new Entry('expired', new Expiring('value', time() - 1))->encode();

        return [$this->put('expired', $expired), $damaged, $stale];
    }

    /**
     * @return Generator<mixed, mixed>
     */
    private static function pair(mixed $key, mixed $value): Generator
    {
        yield $key => $value;
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use DateInterval;
use Orbel\Cache\Cache;
use Orbel\Cache\InvalidKeyException;
use Orbel\Foundation\Application;
use Override;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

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
        $expired = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'expired'));
        $damaged = $this->directory . '/damaged.cache';
        file_put_contents($expired, serialize([time() - 1, 'value', 'expired']));
        file_put_contents($damaged, 'not serialized');

        $this->cache->prune();

        self::assertFileDoesNotExist($expired);
        self::assertFileDoesNotExist($damaged);
        self::assertSame('value', $this->cache->get('later'));
        self::assertSame('value', $this->cache->get('forever'));
    }

    public function testReadingAnExpiredEntryDeletesItsFile(): void
    {
        $expired = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'expired'));
        mkdir($this->directory);
        file_put_contents($expired, serialize([time() - 1, 'value', 'expired']));

        self::assertNull($this->cache->get('expired'));
        self::assertFileDoesNotExist($expired);
    }

    #[RunInSeparateProcess]
    public function testOneWriteInAHundredPrunesTheCache(): void
    {
        require dirname(__DIR__, 2) . '/Fixtures/Overrides/random.php';
        $expired = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'expired'));
        mkdir($this->directory);
        file_put_contents($expired, serialize([time() - 1, 'value', 'expired']));

        $this->cache->set('new', 'value');

        self::assertFileDoesNotExist($expired);
        self::assertSame('value', $this->cache->get('new'));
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
        mkdir($this->directory);
        $file = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'users.1'));
        file_put_contents($file, serialize([0, 'stolen', 'users.2']));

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

        $this->cache->set('text', 'not a number');

        self::assertSame(1, $this->cache->increment('text', 60));
        $lock = sprintf('%s/%s.lock', $this->directory, substr(hash('sha256', 'hits'), 0, 2));
        self::assertSame(0o600, fileperms($lock) & 0o777);

        $locks = glob($this->directory . '/*.lock');

        foreach ($locks === false ? [] : $locks as $lock) {
            unlink($lock);
        }
    }

    public function testIncrementReportsALockThatCannotBeTaken(): void
    {
        $lock = sprintf('%s/%s.lock', $this->directory, substr(hash('sha256', 'hits'), 0, 2));
        mkdir($lock, 0o700, true);

        try {
            $this->expectExceptionObject(new RuntimeException('The lock of the cache cannot be taken.'));
            $this->cache->increment('hits', 60);
        } finally {
            rmdir($lock);
        }
    }

    public function testIncrementReportsACountThatCannotBeStored(): void
    {
        // A folder in place of the file of the key: the new count cannot replace it.
        $taken = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'hits'));
        mkdir($taken . '/inside', 0o700, true);

        try {
            $this->expectExceptionObject(new RuntimeException('The cache cannot store "hits".'));
            $this->cache->increment('hits', 60);
        } finally {
            exec('rm -rf ' . escapeshellarg($this->directory));
        }
    }

    public function testAFolderThatCannotBeCreatedStoresNothing(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'orbel-cache-');
        $cache = new Cache($file . '/cache');

        try {
            self::assertFalse($cache->set('key', 'value'));
        } finally {
            unlink($file);
        }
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

    public function testEachWriteAndDeleteReportsItsSuccess(): void
    {
        self::assertTrue($this->cache->setMultiple(['a' => 1, 5 => 'five']));
        self::assertSame('five', $this->cache->get('5'));
        self::assertTrue($this->cache->delete('a'));
        self::assertTrue($this->cache->delete('missing'));
        self::assertTrue($this->cache->deleteMultiple(['5', 'missing']));
        self::assertTrue($this->cache->clear());
    }

    public function testAWriteThatFailsMakesTheWholeBatchFail(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'orbel-cache-');
        $cache = new Cache($file . '/cache');

        try {
            self::assertFalse($cache->setMultiple(['a' => 1, 'b' => 2]));
        } finally {
            unlink($file);
        }
    }

    public function testANullOrPastTimeToLiveDeletesTheKey(): void
    {
        $this->cache->set('a', 1);
        $this->cache->set('b', 1);

        self::assertTrue($this->cache->set('a', 2, 0));
        self::assertTrue($this->cache->set('b', 2, -5));
        self::assertSame(['a' => null, 'b' => null], $this->cache->getMultiple(['a', 'b']));
    }

    public function testAnEntryExpiresAtItsSecondAndNeedsAnExpiryAndAValue(): void
    {
        mkdir($this->directory);

        $entries = ['now' => [time(), 'value', 'now'], 'no-value' => [0], 'text' => ['soon', 'value', 'text']];

        foreach ($entries as $key => $entry) {
            file_put_contents(sprintf('%s/%s.cache', $this->directory, hash('sha256', $key)), serialize($entry));

            self::assertSame('none', $this->cache->get($key, 'none'), $key);
        }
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

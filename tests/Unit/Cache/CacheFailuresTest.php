<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use Orbel\Cache\Cache;
use Orbel\Cache\CacheException;
use Orbel\Cache\Entry;
use Orbel\Cache\Expiring;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\FailingStream;
use Orbel\Tests\Fixtures\UndeletableEntry;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * What the cache answers when its files cannot be read, written or deleted.
 */
final class CacheFailuresTest extends TestCase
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

    public function testIncrementReportsALockThatCannotBeTaken(): void
    {
        $lock = sprintf('%s/%s.lock', $this->directory, substr(hash('sha256', 'hits'), 0, 2));
        mkdir($lock, 0o700, true);

        try {
            $this->expectException(FilesystemException::class);
            $this->expectExceptionMessage(sprintf('Cannot open "%s": ', $lock));
            $this->cache->increment('hits', 60);
        } finally {
            rmdir($lock);
        }
    }

    public function testAValueIsNotStoredWithoutTheLockOfItsKey(): void
    {
        $lock = sprintf('%s/%s.lock', $this->directory, substr(hash('sha256', 'key'), 0, 2));
        mkdir($lock, 0o700, true);

        try {
            self::assertFalse($this->cache->set('key', 'value'));
            self::assertFileDoesNotExist(sprintf('%s/%s.cache', $this->directory, hash('sha256', 'key')));
        } finally {
            rmdir($lock);
        }
    }

    public function testAnExpiredEntryIsNotDeletedWithoutTheLockOfItsKey(): void
    {
        [$file, $lock] = $this->expiredEntryUnderATakenLock();

        try {
            $this->expectException(CacheException::class);
            $this->cache->get('key');
        } finally {
            rmdir($lock);
            self::assertFileExists($file);
        }
    }

    /**
     * Writes an expired entry of `key` and puts a folder in place of its lock, so the lock cannot be taken.
     *
     * @return array{string, string} The file of the entry and the folder of the lock.
     */
    private function expiredEntryUnderATakenLock(): array
    {
        $hash = hash('sha256', 'key');
        $file = sprintf('%s/%s.cache', $this->directory, $hash);
        $lock = sprintf('%s/%s.lock', $this->directory, substr($hash, 0, 2));
        mkdir($lock, 0o700, true);
        Files::write($file, new Entry('key', new Expiring('value', time() - 1))->encode());

        return [$file, $lock];
    }

    public function testIncrementReportsACountThatCannotBeStored(): void
    {
        // A folder in place of the file of the key: it is no entry, and no file can replace it.
        $taken = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'hits'));
        mkdir($taken . '/inside', 0o700, true);

        try {
            $this->expectException(FilesystemException::class);
            $this->expectExceptionMessage(sprintf('Cannot replace "%s": ', $taken));
            $this->cache->increment('hits', 60);
        } finally {
            Folders::remove($this->directory);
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

    public function testADeleteOrAClearThatFailsReportsIt(): void
    {
        $taken = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'key'));
        mkdir($taken . '/inside', 0o700, true);

        try {
            self::assertFalse($this->cache->delete('key'));
            self::assertFalse($this->cache->clear());
        } finally {
            Folders::remove($this->directory);
        }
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

    public function testPruneLeavesAnEntryItCannotDeleteAndSaysSo(): void
    {
        UndeletableEntry::in($this->directory, function (string $entry): void {
            self::assertFalse($this->cache->prune());
            self::assertFileExists($entry);
        });
    }

    public function testAnEntryThatCannotBeReadIsACacheError(): void
    {
        FailingStream::register();
        FailingStream::$refusesToOpen = true;

        try {
            $this->expectException(CacheException::class);
            $this->expectExceptionMessage(sprintf('Cannot read "%s://cache/', FailingStream::PROTOCOL));
            new Cache(FailingStream::PROTOCOL . '://cache')->get('key');
        } finally {
            FailingStream::unregister();
        }
    }
}

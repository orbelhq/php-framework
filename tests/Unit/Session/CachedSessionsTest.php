<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Session;

use Orbel\Cache\Cache;
use Orbel\Cache\CacheException;
use Orbel\Filesystem\Folders;
use Orbel\Session\CachedSessions;
use Override;
use PHPUnit\Framework\TestCase;

final class CachedSessionsTest extends TestCase
{
    private string $directory;

    private Cache $cache;

    private CachedSessions $store;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-cached-' . bin2hex(random_bytes(4));
        $this->cache = new Cache($this->directory);
        $this->store = new CachedSessions($this->cache);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testAValueIsKeptThenDeletedOnce(): void
    {
        $this->store->set('a', [1], 60);
        $this->cache->set('b', 'text', 60);

        self::assertSame([[1], null, null], array_map($this->store->get(...), ['a', 'b', 'c']));
        self::assertSame([true, false], [$this->store->delete('a'), $this->store->delete('a')]);
    }

    public function testASessionThatCannotBeStoredIsReported(): void
    {
        file_put_contents($this->directory . '-file', '');
        $store = new CachedSessions(new Cache($this->directory . '-file/cache'));

        try {
            $store->set('a', [1], 60);
            self::fail('The failure was hidden.');
        } catch (CacheException $error) {
            self::assertSame('The session could not be stored.', $error->getMessage());
        } finally {
            unlink($this->directory . '-file');
        }
    }
}

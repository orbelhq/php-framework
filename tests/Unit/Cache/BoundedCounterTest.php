<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use Orbel\Cache\BoundedCounter;
use Orbel\Cache\Cache;
use Orbel\Cache\CounterFullException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

final class BoundedCounterTest extends TestCase
{
    /** A window that no test outlasts: it ends in 2286. */
    private const int WINDOW = 10_000_000_000;

    private string $directory;

    private Cache $cache;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-bounded-' . bin2hex(random_bytes(4));
        $this->cache = new Cache($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testAFullFamilyKeepsTheKeysThatItHasAndTakesNoOther(): void
    {
        $counter = new BoundedCounter($this->cache);
        $counter->increment('throttle.ada', self::WINDOW);
        $this->cache->set(self::tally('throttle'), BoundedCounter::KEYS - 1);

        self::assertSame(1, $counter->increment('throttle.last', self::WINDOW));
        self::assertSame(2, $counter->increment('throttle.ada', self::WINDOW));
        self::assertSame(1, $counter->increment('network.ada', self::WINDOW));
        $files = Files::matching($this->directory . '/*.cache');

        try {
            $counter->increment('throttle.eve', self::WINDOW);
            self::fail('A full family should take no new key.');
        } catch (CounterFullException $error) {
            self::assertSame('The counter has 10000 keys already.', $error->getMessage());
        }

        self::assertSame($files, Files::matching($this->directory . '/*.cache'));
    }

    private static function tally(string $family): string
    {
        return sprintf('orbel.counted.%s.%d.0', $family, self::WINDOW);
    }
}

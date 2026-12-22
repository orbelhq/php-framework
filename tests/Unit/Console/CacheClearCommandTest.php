<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Arguments;
use Orbel\Console\Commands\CacheClearCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

final class CacheClearCommandTest extends TestCase
{
    /** A `bootstrap/app.php` that registers a cache of its own, which refuses to delete. */
    private const string REPLACED_CACHE = <<<'PHP'
        <?php

        declare(strict_types=1);

        use Orbel\Foundation\Application;
        use Orbel\Tests\Fixtures\CountingCache;
        use Psr\SimpleCache\CacheInterface;

        $cache = new CountingCache();
        $cache->refusesDeletes = true;
        $app = Application::create(dirname(__DIR__));
        $app->container->instance(CacheInterface::class, $cache);

        return $app;
        PHP;

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-clear-' . bin2hex(random_bytes(4));
        Folders::create($this->project . '/storage/cache', Folders::PRIVATE_FOLDER);
        Files::write($this->project . '/storage/cache/entry.cache', 'cached');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testItEmptiesTheCacheFolder(): void
    {
        self::assertSame([0, "Cache cleared.\n"], $this->clear());
        self::assertFileDoesNotExist($this->project . '/storage/cache/entry.cache');
    }

    public function testItClearsTheCacheThatTheBootstrapRegistersAndTheFiles(): void
    {
        Folders::create($this->project . '/bootstrap', Folders::PRIVATE_FOLDER);
        Files::write($this->project . '/bootstrap/app.php', self::REPLACED_CACHE);

        self::assertSame([1, "Some cache entries could not be deleted.\n"], $this->clear());
        self::assertFileDoesNotExist($this->project . '/storage/cache/entry.cache');
    }

    /**
     * @return array{int, string} the exit code and what the command prints
     */
    private function clear(): array
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $exitCode = new CacheClearCommand($this->project)->run(Arguments::parse([]), new Output($stream));
        rewind($stream);

        return [$exitCode, (string) stream_get_contents($stream)];
    }
}

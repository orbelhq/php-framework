<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use InvalidArgumentException;
use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Observability\Metrics\Steps;
use Orbel\Tests\Cache\TestMemcached;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ProjectCacheTest extends TestCase
{
    /** A class of a project cannot leave a program once it is there. */
    private const string FILE_STORE = <<<'PHP'
        <?php
        namespace Trial;
        final readonly class FileStore implements \Orbel\Cache\CacheStore
        {
            public function __construct(private \Orbel\Config\Settings $settings) {}
            public static function name(): string { return 'WORD'; }
            public function open(): \Psr\SimpleCache\CacheInterface
            {
                $this->settings->text('CACHE_FOLDER');
                return new \Orbel\Tests\Cache\ProjectCache();
            }
        }
        PHP;

    /** @param array<string, string> $settings */
    #[DataProvider('stores')]
    public function testKeepsAnAnswerUntilTheChangeIsStored(string $server, array $settings): void
    {
        TestRedis::empty();
        TestMemcached::empty();
        $site = new WitnessSite('cache', TestDatabase::empty($server), $settings);
        $id = self::shown($site, 'POST /v1/prices', '{"amount":5}')->id;
        self::assertIsString($id);
        $price = "/v1/prices/{$id}";

        $first = self::shown($site, "GET {$price}");
        self::assertEquals($first, self::shown($site, "GET {$price}"));

        $site->call("POST {$price}/refused-changes", '{"amount":6}');
        self::assertEquals($first, self::shown($site, "GET {$price}"));

        $site->call("POST {$price}/changes", '{"amount":7}');
        self::assertSame(7, self::shown($site, "GET {$price}")->amount);
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function stores(): iterable
    {
        $addresses = [
            'REDIS_URL' => (string) getenv('REDIS_URL'),
            'MEMCACHED_URL' => (string) getenv('MEMCACHED_URL'),
        ];

        foreach (['redis', 'memcached'] as $store) {
            yield $store => ['sqlite:', ['CACHE_STORE' => $store, ...$addresses]];
        }

        foreach (TestDatabase::servers() as $name => [$server]) {
            yield "the database {$name}" => [$server, ['CACHE_STORE' => 'database']];
        }
    }

    public function testAsksToEnableTheCacheThatAProjectUses(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CACHE_STORE is missing. Run: orbel add cache');

        new WitnessSite('cache', TestDatabase::empty('sqlite:'));
    }

    public function testNamesTheWordsThatTheProjectCanWrite(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'CACHE_STORE is "memory". Write one of these words: database, redis, memcached (K19).',
        );

        self::start(NewProject::empty(), ['CACHE_STORE' => 'memory']);
    }

    #[RunInSeparateProcess]
    public function testKeepsTheCacheInAStoreOfTheProject(): void
    {
        $project = self::projectWithAStore('file');

        self::start($project, ['CACHE_STORE' => 'file', 'CACHE_FOLDER' => '/tmp']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('database, redis, memcached, file (K19)');

        self::start($project, ['CACHE_STORE' => 'files']);
    }

    #[RunInSeparateProcess]
    public function testDoesNotStartWithoutASettingOfThisStore(): void
    {
        $project = self::projectWithAStore('file');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CACHE_FOLDER is missing.');

        self::start($project, ['CACHE_STORE' => 'file']);
    }

    #[RunInSeparateProcess]
    public function testRefusesAWordOfTheCore(): void
    {
        $project = self::projectWithAStore('redis');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Trial\FileStore::name() gives "redis", which is taken.');

        self::start($project, []);
    }

    private static function projectWithAStore(string $word): string
    {
        $file = 'src/Shop/Infrastructure/FileStore.php';
        $project = NewProject::with($file, str_replace('WORD', $word, self::FILE_STORE));
        require "{$project}/{$file}";

        return $project;
    }

    /** @param array<string, string> $settings */
    private static function start(string $project, array $settings): void
    {
        $given = ['DATABASE_URL' => 'sqlite::memory:', 'TRUSTED_PROXIES' => 'none', ...$settings];

        new CompositionRoot(new CoreSettings($given), new ProjectFolder($project))->app(Steps::ofAStart());
    }

    private static function shown(WitnessSite $site, string $request, string $body = ''): stdClass
    {
        $shown = json_decode($site->call($request, $body)->content);

        return $shown instanceof stdClass ? $shown : self::fail('This is not a price.');
    }
}

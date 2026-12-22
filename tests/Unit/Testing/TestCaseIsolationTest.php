<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use Orbel\Cache\Cache;
use Orbel\Cache\Counter;
use Orbel\Cache\Lock;
use Orbel\Config\Env;
use Orbel\Data\Storage;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Session\Sessions;
use Orbel\Testing\TestCase;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * A project whose `.env` names another storage folder and the database, and whose `bootstrap/app.php` builds a
 * service from the counter of the cache, as a throttle does, and its own storage from `STORAGE_PATH`: each test keeps
 * all of it in its temporary folder.
 */
final class TestCaseIsolationTest extends TestCase
{
    private const string BOOTSTRAP = <<<'PHP'
        <?php

        declare(strict_types=1);

        use Orbel\Cache\Counter;
        use Orbel\Config\Env;
        use Orbel\Data\Storage;
        use Orbel\Foundation\Application;

        $app = Application::create(dirname(__DIR__));
        $app->container->instance('bootstrap.counter', $app->container->make(Counter::class));
        $storage = new Storage($app->container->make(Env::class)->path('STORAGE_PATH'));
        $app->container->instance(Storage::class, $storage);
        $app->container->instance('bootstrap.storage', $storage);

        return $app;
        PHP;

    private static string $project;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        self::$project = sys_get_temp_dir() . '/orbel-isolation-' . bin2hex(random_bytes(4));
        Folders::create(self::$project . '/routes', 0o700);
        Folders::create(self::$project . '/bootstrap', 0o700);
        $routes = ProjectFile::routes("\$router->resource('notes', ['title' => 'required|string']);");
        Files::write(self::$project . '/routes/v1.php', $routes);
        $env = 'STORAGE_PATH=' . self::$project . "/elsewhere\nSTORAGE_DRIVER=database\n";
        Files::write(self::$project . '/.env', $env);
        Files::write(self::$project . '/bootstrap/app.php', self::BOOTSTRAP);
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        Folders::remove(self::$project);
    }

    public function testTheRowsAreJsonFilesOfTheTemporaryFolderWhateverTheEnvSays(): void
    {
        $this->post('/v1/notes', ['title' => 'Buy milk'])->assertCreated();

        self::assertFileExists($this->storage() . '/data/notes.json');
        self::assertDirectoryDoesNotExist(self::$project . '/elsewhere');
    }

    public function testAStorageThatTheBootstrapRegistersIsKept(): void
    {
        $container = $this->app()->container;

        self::assertSame($container->get('bootstrap.storage'), $container->get(Storage::class));
    }

    public function testTheCacheAndTheLocksAreInTheTemporaryFolder(): void
    {
        $container = $this->app()->container;
        $cache = $container->make(Cache::class);
        $cache->set('greeting', 'hello');
        $container->make(Lock::class)->hold('notes', static fn(): bool => true);

        self::assertSame([$cache, $cache], [$container->get(CacheInterface::class), $container->get(Counter::class)]);
        self::assertNotSame([], Files::matching($this->storage() . '/cache/*'));
        self::assertDirectoryExists($this->storage() . '/cache/locks');
        self::assertDirectoryDoesNotExist(self::$project . '/elsewhere');
    }

    public function testAServiceThatTheBootstrapBuildsCountsInTheTemporaryFolder(): void
    {
        $counter = $this->app()->container->get('bootstrap.counter');
        self::assertInstanceOf(Counter::class, $counter);

        self::assertSame(1, $counter->increment('sign-in', 60));
        self::assertSame($this->app()->container->get(Counter::class), $counter);
    }

    public function testNothingOfATestReachesTheNext(): void
    {
        $this->app()->container->make(Cache::class)->set('greeting', 'hello');
        $token = $this->app()->container->make(Sessions::class)->start(['user_id' => 7])->token;
        $this->tearDown();

        self::assertNull($this->app()->container->make(Cache::class)->get('greeting'));
        self::assertNull($this->app()->container->make(Sessions::class)->find($token));
    }

    public function testTheEnvironmentOfTheProcessIsBackAfterTheLoad(): void
    {
        putenv('STORAGE_DRIVER=database');

        try {
            $this->post('/v1/notes', ['title' => 'Buy milk'])->assertCreated();

            self::assertFileExists($this->storage() . '/data/notes.json');
            self::assertFalse(getenv('STORAGE_PATH'));
            self::assertSame('database', getenv('STORAGE_DRIVER'));
        } finally {
            putenv('STORAGE_DRIVER');
        }
    }

    public function testTheTestEnvironmentWinsOverTheProcessForTheTimeOfTheLoad(): void
    {
        putenv('APP_ENV=production');

        try {
            $env = $this->app()->container->make(Env::class);

            self::assertSame(['testing', 'production'], [$env->get('APP_ENV'), getenv('APP_ENV')]);
        } finally {
            putenv('APP_ENV');
        }
    }

    public function testTheTestsRunInTheTestingEnvironmentWithoutARateLimitInTheirWay(): void
    {
        $env = $this->app()->container->make(Env::class);

        self::assertSame(['testing', true, 1_000_000], [
            $env->get('APP_ENV'),
            $env->bool('APP_DEBUG'),
            $env->int('THROTTLE_REQUESTS'),
        ]);
    }

    /**
     * The temporary folder of the test, which the application reads as `STORAGE_PATH`.
     */
    private function storage(): string
    {
        $storage = $this->app()->container->make(Env::class)->get('STORAGE_PATH');
        self::assertStringStartsWith(sys_get_temp_dir() . '/orbel-test-', $storage);

        return $storage;
    }

    #[Override]
    protected function basePath(): string
    {
        return self::$project;
    }
}

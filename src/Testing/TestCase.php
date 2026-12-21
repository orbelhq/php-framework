<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Composer\InstalledVersions;
use Orbel\Data\Storage;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
use Override;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Base class of the tests of a project: each test gets its own application, with an empty storage folder, and
 * sends requests to it in memory: `$this->get('/v1/users')->assertOk()`.
 */
abstract class TestCase extends BaseTestCase
{
    private ?Application $app = null;

    private ?string $storage = null;

    /**
     * @param array<string, string> $headers
     */
    protected function get(string $uri, array $headers = []): TestResponse
    {
        return $this->client()->get($uri, $headers);
    }

    /**
     * @param array<mixed> $json
     * @param array<string, string> $headers
     */
    protected function post(string $uri, array $json = [], array $headers = []): TestResponse
    {
        return $this->client()->post($uri, $json, $headers);
    }

    /**
     * @param array<mixed> $json
     * @param array<string, string> $headers
     */
    protected function patch(string $uri, array $json = [], array $headers = []): TestResponse
    {
        return $this->client()->patch($uri, $json, $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    protected function delete(string $uri, array $headers = []): TestResponse
    {
        return $this->client()->delete($uri, $headers);
    }

    protected function client(): TestClient
    {
        return new TestClient($this->app());
    }

    protected function app(): Application
    {
        if ($this->app === null) {
            $this->storage = sys_get_temp_dir() . '/orbel-test-' . bin2hex(random_bytes(6));
            $this->app = new AppLoader($this->basePath())->load();
            $this->app->container()->instance(Storage::class, new Storage($this->storage));
        }

        return $this->app;
    }

    /**
     * The folder of the project: the root package of Composer.
     */
    protected function basePath(): string
    {
        return InstalledVersions::getRootPackage()['install_path'];
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->storage !== null) {
            self::remove($this->storage);
        }

        $this->app = null;
        $this->storage = null;
    }

    private static function remove(string $path): void
    {
        $entries = is_dir($path) ? scandir($path) : false;

        foreach ($entries === false ? [] : array_diff($entries, ['.', '..']) as $entry) {
            is_dir($path . '/' . $entry) ? self::remove($path . '/' . $entry) : unlink($path . '/' . $entry);
        }

        if (is_dir($path)) {
            rmdir($path);
        }
    }
}

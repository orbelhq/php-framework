<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Composer\InstalledVersions;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
use Override;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Base class of the tests of a project: each test gets its own application, with an empty storage folder, and
 * sends requests to it in memory: `$this->get('/v1/users')->assertOk()`. Its rows, on JSON files whatever
 * `STORAGE_DRIVER` says, its cache, its locks, its sessions and its uploads are in a temporary folder, removed after
 * the test: the services that `bootstrap/app.php` builds from them too.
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
        return $this->app ??= $this->load(sys_get_temp_dir() . '/orbel-test-' . bin2hex(random_bytes(6)));
    }

    /**
     * The variables of the environment of the tests, over those of `.env` and of the process. A project adds or
     * changes its own with `['MAIL_DSN' => 'null://'] + parent::environment()`; `STORAGE_PATH` and `STORAGE_DRIVER`
     * stay those of the temporary folder. Each test has its own cache: a high limit keeps the rate limit away from a
     * test of many requests.
     *
     * @return array<string, string>
     */
    protected function environment(): array
    {
        return ['APP_ENV' => 'testing', 'APP_DEBUG' => 'true', 'THROTTLE_REQUESTS' => '1000000'];
    }

    /**
     * Loads the project with its test environment, `STORAGE_PATH` at this folder and `STORAGE_DRIVER=json`, which
     * the process environment gives over `.env` for the time of the load only: the application reads its environment
     * once.
     */
    private function load(string $storage): Application
    {
        $this->storage = $storage;
        $tests = [...$this->environment(), 'STORAGE_PATH' => $storage, 'STORAGE_DRIVER' => 'json'];
        $project = self::swap($tests);

        try {
            return new AppLoader($this->basePath())->load();
        } finally {
            self::swap($project);
        }
    }

    /**
     * Sets variables of the process environment, null removing one.
     *
     * @param array<string, ?string> $variables
     *
     * @return array<string, ?string> the values they had
     */
    private static function swap(array $variables): array
    {
        $names = array_keys($variables);
        $previous = array_combine($names, array_map(self::variable(...), $names));
        array_walk($variables, self::set(...));

        return $previous;
    }

    private static function variable(string $name): ?string
    {
        $value = getenv($name);

        return $value === false ? null : $value;
    }

    /**
     * A null value removes the variable. The result of putenv() is not read: PHP throws a ValueError for an
     * assignment without a name, and returns false only when the system has no memory left for the environment.
     */
    private static function set(?string $value, string $name): void
    {
        putenv($value === null ? $name : $name . '=' . $value);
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
            Folders::remove($this->storage);
        }

        $this->app = null;
        $this->storage = null;
    }
}

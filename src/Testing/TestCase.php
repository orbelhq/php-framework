<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Composer\InstalledVersions;
use Orbel\Config\Env;
use Orbel\Database\Database;
use Orbel\Database\DatabaseUrl;
use Orbel\Database\Migrator;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Override;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Base class of the tests of a project: each test gets an API of its own, whose tables the migrations just created, and
 * calls it as a client does: `$this->get('/v1/users')->assertOk()`. No test sees what another one or the running API
 * keeps: its cache and its uploads are in a temporary folder, and its database is the one of the tests. With SQLite, it
 * is in memory. On a server, it is `app_test` beside the `app` of `DATABASE_URL`, which the project creates once.
 * The replica of `DATABASE_READ_URL` is never read: the tests have one database.
 */
abstract class TestCase extends BaseTestCase
{
    private ?Application $app = null;

    private ?string $files = null;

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
    protected function put(string $uri, array $json = [], array $headers = []): TestResponse
    {
        return $this->client()->put($uri, $json, $headers);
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
        return $this->app ??= $this->open(sys_get_temp_dir() . '/orbel-test-' . bin2hex(random_bytes(6)));
    }

    /**
     * A service of the API, by its type: `$this->service(UserService::class)`.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $class): object
    {
        return $this->app()->service($class);
    }

    /**
     * The settings of the tests, over those of `.env` and of the process. A project adds its own with
     * `['MAIL_URL' => 'null://'] + parent::settings()`.
     *
     * @return array<string, string>
     */
    protected function settings(): array
    {
        return [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'true',
            'LOG_LEVEL' => 'error',
        ];
    }

    /**
     * The folder of the project: the root package of Composer.
     */
    protected function folder(): string
    {
        return InstalledVersions::getRootPackage()['install_path'];
    }

    private function open(string $files): Application
    {
        $this->files = $files;
        $settings = $this->settings();
        $url = Env::load($this->folder() . '/.env', $settings)->get('DATABASE_URL', DatabaseUrl::DEFAULT);
        $app = Application::open($this->folder(), [
            ...$settings,
            'CACHE_PATH' => $files . '/cache',
            'UPLOAD_PATH' => $files . '/uploads',
            'DATABASE_URL' => DatabaseUrl::forTests($url),
            'DATABASE_READ_URL' => '',
        ]);
        TestDatabase::renew($app->service(Database::class));
        $app->service(Migrator::class)->migrate();

        return $app;
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->files !== null) {
            Folders::remove($this->files);
        }

        $this->app = null;
        $this->files = null;
    }
}

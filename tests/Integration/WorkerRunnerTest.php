<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Cache\Cache;
use Orbel\Cache\Entry;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Foundation\WorkerRunner;
use Orbel\Http\ResponseEmitter;
use Orbel\Log\Logger;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Tests\Fixtures\FrankenPhp;
use Orbel\Tests\Fixtures\RecordingSapi;
use Orbel\Tests\Fixtures\UndeletableEntry;
use Override;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each test runs in its own process: the runner reads the request from the globals of PHP, and a FrankenPHP worker
 * is the function of `tests/Fixtures/frankenphp-worker.php`.
 */
final class WorkerRunnerTest extends TestCase
{
    private const string HEALTH = '{"data":{"status":"ok"}}';

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/health';
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $this->directory = sys_get_temp_dir() . '/orbel-worker-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    #[RunInSeparateProcess]
    public function testOutsideFrankenPhpItServesTheRequestOfTheGlobals(): void
    {
        $this->expectOutputString(self::HEALTH);

        new WorkerRunner($this->app())->run();
    }

    #[RunInSeparateProcess]
    public function testAWorkerServesMaxRequestsThenStops(): void
    {
        require dirname(__DIR__) . '/Fixtures/frankenphp-worker.php';
        $this->expectOutputString(str_repeat(self::HEALTH, 3));

        new WorkerRunner($this->app(), maxRequests: 3)->run();

        self::assertSame(3, FrankenPhp::$requests);
    }

    #[RunInSeparateProcess]
    public function testTheEnvironmentGivesMaxRequests(): void
    {
        require dirname(__DIR__) . '/Fixtures/frankenphp-worker.php';
        $this->expectOutputString(str_repeat(self::HEALTH, 2));

        new WorkerRunner($this->app(env: ['MAX_REQUESTS' => '2']))->run();

        self::assertSame(2, FrankenPhp::$requests);
    }

    #[RunInSeparateProcess]
    public function testAWorkerStopsWhenFrankenPhpEndsIt(): void
    {
        require dirname(__DIR__) . '/Fixtures/frankenphp-worker.php';
        FrankenPhp::$keepRunning = [true, false];
        $this->expectOutputString(str_repeat(self::HEALTH, 2));

        new WorkerRunner($this->app())->run();

        self::assertSame(2, FrankenPhp::$requests);
    }

    #[RunInSeparateProcess]
    public function testAWorkerLogsARequestCutShortAndServesTheNext(): void
    {
        $this->worker(responses: 1);
        FrankenPhp::$cutShort = [1];
        [$app, $log] = $this->loggedApp(['MAX_REQUESTS' => '2']);

        new WorkerRunner($app)->run();

        self::assertSame(2, FrankenPhp::$requests);
        self::assertStringContainsString(
            'NOTICE A request was dropped: Request body incomplete',
            (string) file_get_contents($log),
        );
    }

    #[RunInSeparateProcess]
    public function testAMalformedRequestAnswers400(): void
    {
        $_SERVER['HTTP_HOST'] = 'localhost:99999';
        $this->expectOutputString(
            '{"type":"about:blank","title":"Bad Request","status":400,"detail":"The request is malformed."}',
        );

        $sapi = new RecordingSapi();

        new WorkerRunner($this->app(), new ResponseEmitter($sapi))->run();

        self::assertSame([
            'HTTP/1.1 400 Bad Request',
            'Content-Type: application/problem+json',
            'Cache-Control: no-store',
            'X-Content-Type-Options: nosniff',
            "Content-Security-Policy: default-src 'none'; frame-ancestors 'none'",
            'Referrer-Policy: no-referrer',
        ], array_column($sapi->headers, 0));
    }

    #[RunInSeparateProcess]
    public function testOneWorkerPrunesTheCacheAfterItsFirstResponse(): void
    {
        $this->worker(responses: 1);
        $expired = $this->expired();

        new WorkerRunner($this->app(), maxRequests: 1)->run();

        self::assertFileDoesNotExist($expired);
    }

    #[RunInSeparateProcess]
    public function testAWorkerLeavesThePruneToTheOneThatCountedIt(): void
    {
        $this->worker(responses: 1);
        $this->countPrunes();
        $expired = $this->expired();

        new WorkerRunner($this->app(), maxRequests: 1)->run();

        self::assertFileExists($expired);
    }

    #[RunInSeparateProcess]
    public function testAWorkerChecksThePruneOnlyOnceInItsInterval(): void
    {
        require dirname(__DIR__) . '/Fixtures/frankenphp-worker.php';
        $this->expectOutputString(str_repeat(self::HEALTH, 3));

        $window = intdiv(time(), 900);
        new WorkerRunner($this->app(), maxRequests: 3)->run();

        $cache = new Cache($this->directory . '/cache');
        $count = $cache->get('orbel.cache.pruned.' . $window) ?? $cache->get('orbel.cache.pruned.' . ($window + 1));
        self::assertSame(1, $count);
    }

    #[RunInSeparateProcess]
    public function testAWorkerLogsAnEntryItCannotPruneAndKeepsServing(): void
    {
        $this->worker(responses: 2);
        [$app, $log] = $this->loggedApp();

        UndeletableEntry::in($this->directory . '/cache', static function () use ($app): void {
            new WorkerRunner($app, maxRequests: 2)->run();
        });

        $logged = (string) file_get_contents($log);
        self::assertStringContainsString('ERROR The cache prune could not be counted: Cannot open', $logged);
        self::assertStringContainsString('{"exception":"Orbel\\\\Filesystem\\\\FilesystemException: ', $logged);
        self::assertStringContainsString('WARNING Some expired cache entries are left for the next prune.', $logged);
    }

    #[RunInSeparateProcess]
    public function testAWorkerThatCannotReadTheCountLogsItAndStillPrunes(): void
    {
        $this->worker(responses: 1);
        [$app, $log] = $this->loggedApp();
        $expired = $this->expired();
        $this->unreadableCounts();

        new WorkerRunner($app, maxRequests: 1)->run();

        self::assertFileDoesNotExist($expired);
        self::assertStringContainsString(
            'ERROR The cache prune could not be counted: Cannot read',
            (string) file_get_contents($log),
        );
    }

    #[RunInSeparateProcess]
    public function testInDebugEachRequestIsLogged(): void
    {
        [$app, $log] = $this->loggedApp(debug: true);
        $this->expectOutputString(self::HEALTH);

        new WorkerRunner($app)->run();

        self::assertStringContainsString('GET /health 200', (string) file_get_contents($log));
    }

    /**
     * Loads the FrankenPHP stand-in, which answers each request with the health check.
     */
    private function worker(int $responses): void
    {
        require dirname(__DIR__) . '/Fixtures/frankenphp-worker.php';
        $this->expectOutputString(str_repeat(self::HEALTH, $responses));
    }

    /**
     * Counts a prune in this window and the next, as another worker would have.
     */
    private function countPrunes(): void
    {
        $cache = new Cache($this->directory . '/cache');
        $window = intdiv(time(), 900);

        foreach ([$window, $window + 1] as $count) {
            $cache->increment('orbel.cache.pruned.' . $count, 900);
        }
    }

    /**
     * Writes the prune counts of this window and the next as files that no one can read.
     */
    private function unreadableCounts(): void
    {
        if (posix_geteuid() === 0) {
            self::fail('Run the tests as a user other than root: the superuser reads any file.');
        }

        $window = intdiv(time(), 900);

        foreach ([$window, $window + 1] as $count) {
            $file = sprintf('%s/cache/%s.cache', $this->directory, hash('sha256', 'orbel.cache.pruned.' . $count));
            Files::write($file, 'unreadable');
            chmod($file, 0o000);
        }
    }

    private function expired(): string
    {
        $file = sprintf('%s/cache/%s.cache', $this->directory, hash('sha256', 'old'));
        Folders::create(dirname($file), Folders::PRIVATE_FOLDER);
        Files::write($file, new Entry('old', 'value', time() - 1)->encode());

        return $file;
    }

    /**
     * @param array<string, string> $env
     *
     * @return array{Application, string} the application, and the file of its log
     */
    private function loggedApp(array $env = [], bool $debug = false): array
    {
        $log = $this->directory . '/log';
        Folders::create($this->directory, Folders::PRIVATE_FOLDER);
        $app = $this->app($debug, $env);
        $app->container->instance(LoggerInterface::class, new Logger('debug', $log));

        return [$app, $log];
    }

    /**
     * @param array<string, string> $env
     */
    private function app(bool $debug = false, array $env = []): Application
    {
        $container = new Container();
        $container->instance(Env::class, new Env($env));
        $container->instance(Cache::class, new Cache($this->directory . '/cache'));

        return new Application($container, new Router(), new VersionPolicy(), $debug);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Container\Container;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Foundation\WorkerRunner;
use Orbel\Log\Logger;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Tests\Fixtures\Sapi;
use Override;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each test runs in its own process: the runner reads the request from the globals of PHP, and a FrankenPHP worker
 * is the fake SAPI of `tests/Fixtures/Overrides/sapi.php`.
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

        new WorkerRunner(self::app())->run();
    }

    #[RunInSeparateProcess]
    public function testAWorkerServesMaxRequestsThenStops(): void
    {
        require dirname(__DIR__) . '/Fixtures/Overrides/sapi.php';
        $this->expectOutputString(str_repeat(self::HEALTH, 3));

        new WorkerRunner(self::app(), maxRequests: 3)->run();

        self::assertSame(3, Sapi::$requests);
    }

    #[RunInSeparateProcess]
    public function testTheServerGivesMaxRequests(): void
    {
        require dirname(__DIR__) . '/Fixtures/Overrides/sapi.php';
        $_SERVER['MAX_REQUESTS'] = '2';
        $this->expectOutputString(str_repeat(self::HEALTH, 2));

        new WorkerRunner(self::app())->run();

        self::assertSame(2, Sapi::$requests);
    }

    #[RunInSeparateProcess]
    public function testAWorkerStopsWhenFrankenPhpEndsIt(): void
    {
        require dirname(__DIR__) . '/Fixtures/Overrides/sapi.php';
        Sapi::$keepRunning = [true, false];
        $this->expectOutputString(str_repeat(self::HEALTH, 2));

        new WorkerRunner(self::app())->run();

        self::assertSame(2, Sapi::$requests);
    }

    #[RunInSeparateProcess]
    public function testInDebugEachRequestIsLogged(): void
    {
        mkdir($this->directory);
        $log = $this->directory . '/log';
        $app = self::app(debug: true);
        $app->container->instance(LoggerInterface::class, new Logger('debug', $log));
        $this->expectOutputString(self::HEALTH);

        new WorkerRunner($app)->run();

        self::assertStringContainsString('GET /health 200', (string) file_get_contents($log));
    }

    private static function app(bool $debug = false): Application
    {
        return new Application(new Container(), new Router(), new VersionPolicy(), $debug);
    }
}

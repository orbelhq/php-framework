<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Foundation\WorkerRunner;
use Orbel\Http\ResponseEmitter;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Tests\Fixtures\RecordingSapi;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A PHP warning of a route answers a problem, never the text of PHP: each test runs in its own process, since the
 * runner reads the request from the globals and sets `display_errors`.
 */
final class WorkerErrorsTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testAWarningOfARouteAnswers500WithTheIdOfTheRequest(): void
    {
        $_SERVER = [...$_SERVER, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/warn', 'SERVER_PROTOCOL' => 'HTTP/1.1'];
        error_reporting(E_ALL);
        $sapi = new RecordingSapi();
        $this->expectOutputString('{"type":"about:blank","title":"Internal Server Error","status":500}');

        new WorkerRunner(self::app(new CollectingLogger()), new ResponseEmitter($sapi))->run();

        self::assertSame(500, $sapi->status);
        self::assertSame('0', ini_get('display_errors'));
        self::assertNotSame([], preg_grep('/^X-Request-Id: /', $sapi->headers));
    }

    public function testAFatalErrorIsLoggedAndAnswered500(): void
    {
        $command = [PHP_BINARY, '-d', 'memory_limit=16M', dirname(__DIR__) . '/Fixtures/exhausted-worker.php'];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        [$output, $log] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
        proc_close($process);

        self::assertSame('{"type":"about:blank","title":"Internal Server Error","status":500}', $output);
        $stopped = 'CRITICAL PHP stopped: Allowed memory size of 16777216 bytes exhausted';
        self::assertStringContainsString($stopped, (string) $log);
    }

    private static function app(LoggerInterface $logger): Application
    {
        $container = new Container();
        $container->instance(Env::class, new Env([]));
        $container->instance(LoggerInterface::class, $logger);
        $app = new Application($container);
        $app->router->get('/warn', static fn(): array => ['warned' => trigger_error('Undefined key', E_USER_WARNING)]);

        return $app;
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Orbel\Foundation\Application;
use Orbel\Foundation\WorkerRunner;
use Orbel\Http\ResponseEmitter;
use Orbel\Routing\Route;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Tests\Fixtures\RecordingSapi;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A PHP warning of a route answers a problem, never the text of PHP: each test runs in its own process, since the
 * runner reads the request from the globals and sets `display_errors`.
 */
final class WorkerErrorsTest extends TestCase
{
    private const string STOPPED = 'CRITICAL PHP stopped: Allowed memory size of 16777216 bytes exhausted';

    #[RunInSeparateProcess]
    public function testAWarningOfARouteAnswers500WithTheIdOfTheRequest(): void
    {
        $_SERVER = [...$_SERVER, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/warn', 'SERVER_PROTOCOL' => 'HTTP/1.1'];
        $_SERVER['HTTP_X_REQUEST_ID'] = '7';
        error_reporting(E_ALL);
        $sapi = new RecordingSapi();
        $this->expectOutputString('{"type":"about:blank","title":"Internal Server Error","status":500,'
            . '"instance":"urn:orbel:request:7"}');

        new WorkerRunner(self::app(new CollectingLogger()), new ResponseEmitter($sapi))->run();

        self::assertSame(500, $sapi->status);
        self::assertSame('0', ini_get('display_errors'));
        self::assertContains('X-Request-Id: 7', $sapi->headers);
    }

    public function testAFatalErrorIsLoggedAndAnswered500(): void
    {
        [$output, $log] = self::stopped('run');

        self::assertSame('{"type":"about:blank","title":"Internal Server Error","status":500}', $output);
        self::assertStringContainsString(self::STOPPED, $log);
    }

    public function testAFatalErrorIsLoggedAndLeftForTheServerToAnswer(): void
    {
        [$output, $log] = self::stopped('serve');

        self::assertSame('', $output);
        self::assertStringContainsString(self::STOPPED, $log);
    }

    #[TestWith(['run', '{"type":"about:blank","title":"Internal Server Error","status":500}'])]
    #[TestWith(['serve', ''])]
    public function testAHandlerThatExitsIsLoggedAndNeverAnswersAnEmpty200(string $method, string $answer): void
    {
        [$output, $log] = self::stopped($method, 'exit');

        self::assertSame($answer, $output);
        self::assertStringContainsString('CRITICAL The code called exit() before the answer', $log);
    }

    /**
     * @return array{string, string} what a worker that fills its memory, or exits, wrote on its output, and its log
     */
    private static function stopped(string $method, string $route = 'fill'): array
    {
        $worker = dirname(__DIR__) . '/Fixtures/stopped-worker.php';
        $command = [PHP_BINARY, '-d', 'memory_limit=16M', $worker, $method, $route];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $written = [(string) stream_get_contents($pipes[1]), (string) stream_get_contents($pipes[2])];
        proc_close($process);

        return $written;
    }

    private static function app(LoggerInterface $logger): Application
    {
        $warn = static fn(): array => ['warned' => trigger_error('Undefined key', E_USER_WARNING)];
        $app = Api::of([Route::get('/warn', $warn)]);
        $app->container->instance(LoggerInterface::class, $logger);

        return $app;
    }
}

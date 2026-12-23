<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use LogicException;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Http\HttpException;
use Orbel\Http\UnsafeBodyException;
use Orbel\Log\Logger;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\AlreadyCancelled;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Tests\Fixtures\ForeignScripts;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What a developer reads in the log to follow a request and to find why it failed.
 */
final class LoggingTest extends TestCase
{
    private const array SAVE = [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'post_notes', 'arguments' => []],
    ];

    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-logging-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->file);
    }

    public function testALineOfAControllerCarriesTheIdOfItsRequest(): void
    {
        $client = $this->client();

        $client->post('/notes', [], ['X-Request-Id' => 'r1']);
        $client->post('/notes', [], ['X-Request-Id' => 'r2']);

        self::assertSame(
            ['INFO Note 3 saved {"request_id":"r1"}', 'INFO Note 3 saved {"request_id":"r2"}'],
            $this->lines(),
        );
    }

    public function testALineOfAToolCallCarriesTheIdOfTheMcpRequest(): void
    {
        $this->client()->post('/mcp', self::SAVE, ['X-Request-Id' => 'r1']);

        self::assertSame(['INFO Note 3 saved {"request_id":"r1"}'], $this->lines());
    }

    public function testALineCarriesTheTraceThatTheRequestBelongsTo(): void
    {
        $trace = '4bf92f3577b34da6a3ce929d0e0e4736';
        $sent = ['X-Request-Id' => 'r1', 'traceparent' => '00-' . $trace . '-00f067aa0ba902b7-01'];
        $this->client()->post('/notes', [], $sent);
        $this->client()->get('/closed', $sent);
        $ids = sprintf('"request_id":"r1","trace_id":"%s"}', $trace);

        self::assertSame('INFO Note 3 saved {' . $ids, $this->lines()[0] ?? null);
        self::assertStringEndsWith('"path":"/closed",' . $ids, $this->lines()[1] ?? '');
    }

    public function testALineAfterAFailedRequestHasNoId(): void
    {
        $app = self::app(new Logger('info', $this->file));
        new TestClient($app)->get('/closed', ['X-Request-Id' => 'r1']);
        $app->container->make(LoggerInterface::class)->info('Pruned');

        self::assertSame('INFO Pruned', $this->lines()[1] ?? null);
    }

    public function testAServerErrorIsLoggedOnOneLineWithItsRequestAndItsCause(): void
    {
        self::assertSame(503, $this->client()->get('/closed?token=s3cret', ['X-Request-Id' => 'r1'])->status());

        $line = $this->lines()[0] ?? '';
        self::assertStringStartsWith(
            'ERROR Request failed: Orbel\Http\HttpException: Closed. {"exception":{"class":',
            $line,
        );
        self::assertStringContainsString('"previous":["LogicException: No\nstock at ' . __FILE__, $line);
        self::assertStringEndsWith('"method":"GET","path":"/closed","request_id":"r1"}', $line);
        self::assertStringNotContainsString('s3cret', $line);
        self::assertCount(1, $this->lines());
    }

    public function testARefusalOfABusinessRuleIsAnAnswerThatTheLogDoesNotTell(): void
    {
        $logger = new CollectingLogger();
        $response = new TestClient(self::app($logger))->post('/orders/7/cancel');

        self::assertSame(409, $response->status());
        self::assertSame('application/problem+json', $response->header('Content-Type'));
        self::assertSame('Order 7 is already cancelled.', $response->json()['detail'] ?? null);
        self::assertSame([], $logger->contexts);
    }

    public function testAnErrorThatRepeatsTheRequestCannotForgeItsFields(): void
    {
        $this->client()->get('/echoed', ['X-Request-Id' => 'r1', 'X-Name' => '{path} {exception} {request_id}']);

        $line = $this->lines()[0] ?? '';
        self::assertStringContainsString('RuntimeException: No {path} {exception} {request_id} {"exception":', $line);
        self::assertStringEndsWith('"method":"GET","path":"/echoed","request_id":"r1"}', $line);
    }

    public function testALineOfAControllerCarriesTheIdOfItsRequestInAnotherLogger(): void
    {
        $logger = new CollectingLogger();
        new TestClient(self::app($logger))->post('/notes', [], ['X-Request-Id' => 'r1']);

        self::assertSame(['info Note {id} saved'], $logger->lines);
        self::assertSame([['id' => 3, 'request_id' => 'r1']], $logger->contexts);
    }

    public function testAnotherLoggerReceivesTheExceptionAndItsRequest(): void
    {
        $logger = new CollectingLogger();
        new TestClient(self::app($logger))->get('/closed', ['X-Request-Id' => 'r1']);
        $context = $logger->contexts[0] ?? [];

        self::assertInstanceOf(HttpException::class, $context['exception'] ?? null);
        unset($context['exception']);
        self::assertSame(
            [
                'error' => HttpException::class . ': Closed.',
                'method' => 'GET',
                'path' => '/closed',
                'request_id' => 'r1',
            ],
            $context,
        );
    }

    public function testAPageThatCouldRunScriptsOfAnotherSiteIsAnErrorReportedToTheLogger(): void
    {
        $logger = new CollectingLogger();
        $app = self::app($logger)->use(new ForeignScripts());
        $response = new TestClient($app)->get('/missing');

        self::assertSame(500, $response->status());
        self::assertSame("default-src 'none'; frame-ancestors 'none'", $response->header('Content-Security-Policy'));
        self::assertSame($response->header('X-Request-Id'), $logger->contexts[0]['request_id'] ?? null);
        self::assertInstanceOf(UnsafeBodyException::class, $logger->contexts[0]['exception'] ?? null);
    }

    /**
     * @param array<string, string> $settings
     */
    #[TestWith([[], 'DEBUG'])]
    #[TestWith([['ACCESS_LOG_LEVEL' => 'Notice'], 'NOTICE'])]
    public function testTheLineOfARequestHasTheLevelOfItsSetting(array $settings, string $level): void
    {
        $app = Api::with($settings);
        $app->container->instance(LoggerInterface::class, new Logger('debug', $this->file));
        new TestClient($app)->get('/health?token=s3cret', ['X-Request-Id' => 'r1']);

        self::assertMatchesRegularExpression(
            sprintf('#^%s GET /health 200 \d+\.\d ms {"request_id":"r1"}$#', $level),
            $this->lines()[0] ?? '',
        );
    }

    public function testAWrongLevelOfTheLineStopsTheStart(): void
    {
        $this->expectExceptionMessage('Unknown log level "loud": use debug, info,');

        Api::with(['ACCESS_LOG_LEVEL' => 'loud']);
    }

    private function client(): TestClient
    {
        return new TestClient(self::app(new Logger('info', $this->file)));
    }

    private static function app(LoggerInterface $logger): Application
    {
        $save = static fn(LoggerInterface $log): null => $log->info('Note {id} saved', ['id' => 3]);
        $app = Api::of([
            Route::post('/notes', $save)->mcp(),
            Route::get('/echoed', self::echoed(...)),
            Route::get('/closed', self::closed(...)),
            Route::post('/orders/{id:int}/cancel', static fn(int $id): never => throw new AlreadyCancelled($id)),
        ]);
        $app->container->instance(LoggerInterface::class, $logger);

        return $app;
    }

    private static function echoed(ServerRequestInterface $request): never
    {
        throw new RuntimeException('No ' . $request->getHeaderLine('X-Name'));
    }

    private static function closed(): never
    {
        throw new HttpException(503, 'Closed.', new LogicException("No\nstock"));
    }

    /**
     * @return list<string> each line without its date and time
     */
    private function lines(): array
    {
        $lines = file($this->file, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        return array_map(static fn(string $line): string => substr($line, 20), $lines);
    }
}

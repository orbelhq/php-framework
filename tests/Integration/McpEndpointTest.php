<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Foundation\Application;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\AddHeader;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\ArrayCounter;
use Orbel\Tests\Fixtures\RecordPaths;
use Orbel\Tests\Fixtures\ToolClient;
use Orbel\Throttle\Throttle;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class McpEndpointTest extends TestCase
{
    private const array PING = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];

    public function testNotificationsAreAccepted(): void
    {
        self::client()->post('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
    }

    public function testTheEndpointOnlyReadsJson(): void
    {
        // A web page of another site can send text/plain without a CORS preflight.
        self::client()->post('/mcp', self::PING, ['Content-Type' => 'text/plain'])->assertStatus(415);
    }

    public function testTheEndpointOnlyAcceptsPost(): void
    {
        self::client()->get('/mcp')->assertStatus(405)->assertHeader('Allow', 'POST');
    }

    #[TestWith(['null', 403])]
    #[TestWith(['http://localhost:9000', 403])]
    #[TestWith(['http://localhost', 403])]
    #[TestWith(['http://LOCALHOST:8000', 200])]
    public function testTheEndpointOnlyTakesMessagesFromItsOwnOrigin(string $origin, int $status): void
    {
        self::from($origin)->assertStatus($status);
    }

    public function testAMessageFromAnotherSiteIsRefused(): void
    {
        self::from('https://evil.example')
            ->assertStatus(403)
            ->assertJsonPath('detail', 'MCP messages from another origin are refused.');
    }

    public function testTheOriginIsAHostOfTheApi(): void
    {
        $headers = ['Host' => 'api.example.com', 'Origin' => 'https://api.example.com'];

        self::client()->post('/mcp', self::PING, $headers)->assertStatus(403);
        self::client(['APP_HOSTS' => 'api.example.com'])->post('/mcp', self::PING, $headers)->assertOk();
    }

    public function testACallPassesTheMiddlewaresOfTheApiOnceAndThoseOfItsRoute(): void
    {
        [$api, $route] = [new RecordPaths(), new RecordPaths()];
        $app = self::app()->use($api, AddHeader::class)->routes([
            Route::group('/admin')->use($route)->routes([Route::get('', static fn(): array => [])->mcp()]),
        ]);
        $agent = new ToolClient($app);

        $agent->send('ping')->assertJsonPath('result.resultType', 'complete');
        $agent->send('ping')->assertHeader('X-Orbel-Test', 'yes');
        self::assertFalse($agent->call('get_admin')['isError']);
        self::assertSame([['/mcp', '/mcp', '/mcp'], ['/admin']], [$api->paths, $route->paths]);
    }

    public function testACallCountsOnceInTheThrottleOfTheApi(): void
    {
        $agent = new ToolClient(self::app()->use(new Throttle(new ArrayCounter())->allowing(1, 3600)));

        $agent->send('tools/call', ['name' => 'get_ping'])
            ->assertHeader('RateLimit-Policy', '"1-per-3600s";q=1;w=3600')
            ->assertJsonPath('result.isError', false);
        $agent->send('tools/call', ['name' => 'get_ping'])->assertStatus(429);
    }

    public function testACallCountsInTheThrottleOfItsRoute(): void
    {
        $limited = Route::get('/limited', static fn(): array => [])
            ->use(new Throttle(new ArrayCounter())->allowing(1, 3600))
            ->mcp();
        $agent = new ToolClient(Api::of([$limited]));

        self::assertFalse($agent->call('get_limited')['isError']);
        self::assertTrue($agent->call('get_limited')['isError']);
    }

    public function testWithoutAToolThereIsNoEndpoint(): void
    {
        new TestClient(Api::with())->post('/mcp', self::PING)->assertNotFound();
    }

    /**
     * @param array<string, string> $settings
     */
    private static function app(array $settings = []): Application
    {
        return Api::of([Route::get('/ping', static fn(): array => [])->mcp()], $settings);
    }

    /**
     * @param array<string, string> $settings
     */
    private static function client(array $settings = []): TestClient
    {
        return new TestClient(self::app($settings));
    }

    public function testTheServerHasTheNameOfTheApi(): void
    {
        $app = self::app(['APP_NAME' => 'Shop', 'APP_VERSION' => '2.1.0']);
        $answer = new ToolClient($app)->send('initialize', ['protocolVersion' => '2025-06-18']);

        $answer->assertJsonPath('result.serverInfo', ['name' => 'Shop', 'version' => '2.1.0']);
    }

    private static function from(string $origin): TestResponse
    {
        return self::client()->post('/mcp', self::PING, ['Host' => 'localhost:8000', 'Origin' => $origin]);
    }
}

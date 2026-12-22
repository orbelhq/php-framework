<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Closure;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Foundation\Hosts;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\AddHeader;
use Orbel\Tests\Fixtures\ArrayCounter;
use Orbel\Tests\Fixtures\JsonPath;
use Orbel\Tests\Fixtures\RecordPaths;
use Orbel\Throttle\Throttle;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The HTTP side of the MCP endpoint: what it accepts, from whom, and through which middleware.
 */
final class McpEndpointTest extends TestCase
{
    private const array PING = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];

    private const array CALL_ADMIN = [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'get_admin'],
    ];

    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = new TestClient(self::app(self::ping(...)));
    }

    public function testNotificationsAreAccepted(): void
    {
        $response = $this->client->post('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);

        self::assertSame(202, $response->status());
    }

    public function testTheEndpointOnlyReadsJson(): void
    {
        // A web page of another site can send text/plain without a CORS preflight.
        self::assertSame(415, $this->client->post('/mcp', self::PING, ['Content-Type' => 'text/plain'])->status());
    }

    public function testTheEndpointOnlyAcceptsPost(): void
    {
        $response = $this->client->get('/mcp');

        self::assertSame(405, $response->status());
        self::assertSame('POST', $response->header('Allow'));
    }

    public function testTheEndpointRunsGlobalMiddleware(): void
    {
        $app = self::app(self::ping(...));
        $app->middleware(AddHeader::class);

        $response = new TestClient($app)->post('/mcp', self::PING);

        self::assertSame(['jsonrpc' => '2.0', 'id' => 1, 'result' => []], $response->json());
        self::assertSame('yes', $response->header('X-Orbel-Test'));
    }

    #[TestWith(['null', 403])]
    #[TestWith(['http://localhost:9000', 403])]
    #[TestWith(['http://localhost', 403])]
    #[TestWith(['http://LOCALHOST:8000', 200])]
    public function testTheEndpointOnlyTakesMessagesFromItsOwnOrigin(string $origin, int $status): void
    {
        self::assertSame($status, $this->fromOrigin($origin)->status());
    }

    public function testAMessageFromAnotherSiteIsRefused(): void
    {
        $foreign = $this->fromOrigin('https://evil.example');

        self::assertSame(403, $foreign->status());
        self::assertSame('MCP messages from another origin are refused.', $foreign->json()['detail'] ?? null);
    }

    public function testTheOriginIsAHostOfTheApi(): void
    {
        $headers = ['Host' => 'api.example.com', 'Origin' => 'https://api.example.com'];
        $app = self::app(self::ping(...));

        self::assertSame(403, new TestClient($app)->post('/mcp', self::PING, $headers)->status());

        $app->container->instance(Hosts::class, new Hosts(['api.example.com']));

        self::assertSame(200, new TestClient($app)->post('/mcp', self::PING, $headers)->status());
    }

    public function testAMessageWithoutOriginIsAccepted(): void
    {
        self::assertSame(200, $this->client->post('/mcp', self::PING)->status());
        self::assertSame(403, $this->client->post('/mcp', self::PING, ['Origin' => 'null'])->status());
    }

    public function testAToolCallGoesThroughTheGlobalMiddlewareAgain(): void
    {
        $paths = new RecordPaths();
        $app = self::app(self::admin(...));
        $app->middleware($paths);
        $params = ['name' => 'get_admin', 'arguments' => []];
        $call = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => $params];

        new TestClient($app)->post('/mcp', $call);

        // A middleware that guards a path also guards the tool of the route on that path.
        self::assertSame(['/mcp', '/admin'], $paths->paths);
    }

    public function testAToolCallCountsOnceInTheThrottle(): void
    {
        $app = self::app(self::admin(...));
        $app->middleware(new Throttle(new ArrayCounter())->allowing(1, 3600));
        $client = new TestClient($app);
        $first = $client->post('/mcp', self::CALL_ADMIN);

        self::assertSame('0', $first->header('RateLimit-Remaining'));
        self::assertFalse(JsonPath::at($first->json(), 'result.isError'));
        self::assertSame(429, $client->post('/mcp', self::CALL_ADMIN)->status());
    }

    public function testAToolCallStillCountsInTheThrottleOfItsRoute(): void
    {
        $app = self::app(self::limitedAdmin(...));
        $app->middleware(new Throttle(new ArrayCounter()));
        $client = new TestClient($app);
        $client->post('/mcp', self::CALL_ADMIN);

        self::assertTrue(JsonPath::at($client->post('/mcp', self::CALL_ADMIN)->json(), 'result.isError'));
    }

    public function testWithoutExposedRoutesThereIsNoEndpoint(): void
    {
        $app = new Application(new Container());

        self::assertSame(404, new TestClient($app)->post('/mcp', self::PING)->status());
    }

    /**
     * @param Closure(Router): void $routes
     */
    private static function app(Closure $routes): Application
    {
        $app = new Application(new Container());
        $app->routes($routes);

        return $app;
    }

    private static function ping(Router $router): void
    {
        $router->get('/ping', static fn(): array => [])->mcp();
    }

    private static function admin(Router $router): void
    {
        $router->get('/admin', static fn(): array => ['secret' => true])->mcp();
    }

    private static function limitedAdmin(Router $router): void
    {
        $router->get('/admin', static fn(): array => ['secret' => true])
            ->middleware(new Throttle(new ArrayCounter())->allowing(1, 3600))
            ->mcp();
    }

    private function fromOrigin(string $origin): TestResponse
    {
        return $this->client->post('/mcp', self::PING, ['Host' => 'localhost:8000', 'Origin' => $origin]);
    }
}

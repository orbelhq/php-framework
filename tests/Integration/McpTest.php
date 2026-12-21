<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\AddHeader;
use Orbel\Tests\Fixtures\RecordPaths;
use Orbel\Tests\Fixtures\UserController;
use Override;
use PHPUnit\Framework\TestCase;

final class McpTest extends TestCase
{
    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy(), debug: false);
        $app->routes(static function (Router $router): void {
            $router->version(1, static function (Router $router): void {
                $router->get('/users/{id:int}', [UserController::class, 'show'])->summary('Show a user')->mcp();
                $router->post(
                    '/users',
                    [UserController::class, 'store'],
                )->summary('Create a user')->rules(['name' => 'required|string|max:80'])->mcp();
                $router->delete('/users/{id:int}', [UserController::class, 'destroy']);
                $router->get('/users', [UserController::class, 'index'])->summary('List the users')->mcp();
            });
        });

        $this->client = new TestClient($app);
    }

    public function testOnlyTheExposedRoutesAreListed(): void
    {
        $result = $this->rpc('tools/list')->json()['result'] ?? null;

        self::assertIsArray($result);
        self::assertSame(['tools'], array_keys($result));
        self::assertSame(['get_v1_users_id', 'post_v1_users', 'get_v1_users'], array_column($this->tools(), 'name'));
    }

    public function testAToolTakesThePathParametersOfItsRoute(): void
    {
        self::assertSame([
            'name' => 'get_v1_users_id',
            'title' => 'Show a user',
            'description' => 'Show a user',
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['id' => ['type' => 'integer']],
                'required' => ['id'],
            ],
            'annotations' => ['readOnlyHint' => true],
        ], $this->tools()[0]);
    }

    public function testAToolTakesTheRulesOfItsRoute(): void
    {
        self::assertSame([
            'name' => 'post_v1_users',
            'title' => 'Create a user',
            'description' => 'Create a user',
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['name' => ['type' => 'string', 'maxLength' => 80]],
                'required' => ['name'],
            ],
            'annotations' => ['readOnlyHint' => false],
        ], $this->tools()[1]);
    }

    public function testAToolOfAListTakesThePageParameters(): void
    {
        self::assertSame([
            'name' => 'get_v1_users',
            'title' => 'List the users',
            'description' => 'List the users',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
                ],
            ],
            'annotations' => ['readOnlyHint' => true],
        ], $this->tools()[2]);
    }

    public function testACallRunsTheRouteAndReturnsItsResponse(): void
    {
        $result = $this->rpc('tools/call', ['name' => 'get_v1_users_id', 'arguments' => ['id' => 1]])->json()['result'];

        self::assertSame([
            'content' => [['type' => 'text', 'text' => '{"data":{"id":1,"name":"Ada"}}']],
            'isError' => false,
            'structuredContent' => ['data' => ['id' => 1, 'name' => 'Ada']],
        ], $result);
    }

    public function testAnAnswerIsJson(): void
    {
        self::assertSame('application/json', $this->rpc('tools/list')->header('Content-Type'));
    }

    public function testValidationErrorsAreToolErrors(): void
    {
        $result = $this->rpc(
            'tools/call',
            ['name' => 'post_v1_users', 'arguments' => ['name' => '']],
        )->json()['result'];

        self::assertIsArray($result);
        self::assertTrue($result['isError']);
        self::assertIsArray($result['structuredContent']);
        self::assertSame(422, $result['structuredContent']['status']);
    }

    public function testAnArgumentThatNoRouteAcceptsIsAToolError(): void
    {
        $call = ['name' => 'get_v1_users_id', 'arguments' => ['id' => 'abc']];
        $result = $this->rpc('tools/call', $call)->json()['result'];
        $error = 'The arguments of get_v1_users_id do not match its path /v1/users/{id:int}.';

        self::assertSame(['content' => [['type' => 'text', 'text' => $error]], 'isError' => true], $result);
    }

    public function testRoutesWithoutMcpAreNotTools(): void
    {
        $response = $this->rpc('tools/call', ['name' => 'delete_v1_users_id', 'arguments' => ['id' => 1]]);

        self::assertSame(['code' => -32602, 'message' => 'Unknown tool'], $response->json()['error']);
    }

    public function testAToolCallReachesTheRouteOfItsToolOnly(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(static function (Router $router): void {
            $router->get('/v1/items/{name}', static fn(string $name): array => ['item' => $name])->mcp();
            $router->get('/v1/items', static fn(): array => ['route' => 'list, not a tool']);
            $router->get('/v1/items/new', static fn(): array => ['route' => 'form, not a tool']);
        });
        $client = new TestClient($app);
        $call = static fn(array $arguments): mixed => $client->post('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'get_v1_items_name', 'arguments' => $arguments],
        ])->json()['result'] ?? null;
        $required = 'The argument "name" is required: a string or a number, not empty.';

        foreach ([[], ['name' => ''], ['name' => null], ['name' => ['lamp']]] as $arguments) {
            $expected = ['content' => [['type' => 'text', 'text' => $required]], 'isError' => true];
            self::assertSame($expected, $call($arguments));
        }

        $other = 'The arguments of get_v1_items_name do not match its path /v1/items/{name}.';
        $expected = ['content' => [['type' => 'text', 'text' => $other]], 'isError' => true];
        self::assertSame($expected, $call(['name' => 'new']));
        $found = $call(['name' => 'a lamp/b']);
        self::assertIsArray($found);
        self::assertSame(['data' => ['item' => 'a%20lamp%2Fb']], $found['structuredContent'] ?? null);
    }

    public function testNotificationsAreAccepted(): void
    {
        $response = $this->client->post('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);

        self::assertSame(202, $response->status());
    }

    public function testTheEndpointOnlyReadsJson(): void
    {
        // A web page of another site can send text/plain without a CORS preflight.
        $message = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];

        self::assertSame(415, $this->client->post('/mcp', $message, ['Content-Type' => 'text/plain'])->status());
    }

    public function testTheEndpointOnlyAcceptsPost(): void
    {
        $response = $this->client->get('/mcp');

        self::assertSame(405, $response->status());
        self::assertSame('POST', $response->header('Allow'));
    }

    public function testTheEndpointRunsGlobalMiddleware(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(static function (Router $router): void {
            $router->get('/ping', static fn(): array => [])->mcp();
        });
        $app->middleware(AddHeader::class);

        $response = new TestClient($app)->post('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);

        self::assertSame(['jsonrpc' => '2.0', 'id' => 1, 'result' => []], $response->json());
        self::assertSame('yes', $response->header('X-Orbel-Test'));
    }

    public function testTheEndpointOnlyTakesMessagesFromItsOwnOrigin(): void
    {
        $send = fn(string $origin): TestResponse => $this->client->post(
            '/mcp',
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'],
            ['Host' => 'api.example.com:8000', 'Origin' => $origin],
        );
        $foreign = $send('https://evil.example');

        self::assertSame(403, $foreign->status());
        self::assertSame('MCP messages from another origin are refused.', $foreign->json()['detail'] ?? null);
        self::assertSame(403, $send('null')->status());
        self::assertSame(403, $send('http://api.example.com:9000')->status());
        self::assertSame(403, $send('http://api.example.com')->status());
        self::assertSame(200, $send('http://API.example.com:8000')->status());
        self::assertSame(200, $this->rpc('ping')->status());
        $message = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];
        self::assertSame(403, $this->client->post('/mcp', $message, ['Origin' => 'null'])->status());
    }

    public function testAToolCallGoesThroughTheGlobalMiddlewareAgain(): void
    {
        $paths = new RecordPaths();
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(static function (Router $router): void {
            $router->get('/admin', static fn(): array => ['secret' => true])->mcp();
        });
        $app->middleware($paths);
        $message = ['name' => 'get_admin', 'arguments' => []];

        $call = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => $message];
        new TestClient($app)->post('/mcp', $call);

        // A middleware that guards a path also guards the tool of the route on that path.
        self::assertSame(['/mcp', '/admin'], $paths->paths);
    }

    public function testWithoutExposedRoutesThereIsNoEndpoint(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());

        self::assertSame(
            404,
            new TestClient($app)->post('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->status(),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tools(): array
    {
        $result = $this->rpc('tools/list')->json()['result'] ?? null;
        self::assertIsArray($result);
        $tools = $result['tools'] ?? null;
        self::assertIsList($tools);

        /** @var list<array<string, mixed>> $tools */
        return $tools;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function rpc(string $method, array $params = []): TestResponse
    {
        $response = $this->client->post(
            '/mcp',
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
        );

        self::assertSame(200, $response->status());

        return $response;
    }
}

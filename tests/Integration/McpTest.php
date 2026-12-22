<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\AlreadyCancelled;
use Orbel\Tests\Fixtures\JsonPath;
use Orbel\Tests\Fixtures\UserController;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class McpTest extends TestCase
{
    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $app = new Application(new Container(), debug: false);
        $app->routes(static fn(Router $router) => $router->version(1, self::v1(...)));
        $this->client = new TestClient($app);
    }

    private static function v1(Router $router): void
    {
        $router->get('/users/{id:int}', [UserController::class, 'show'])->summary('Show a user')->mcp();
        $router->post('/users', [UserController::class, 'store'])
            ->summary('Create a user')
            ->rules(['name' => 'required|string|max:80'])
            ->mcp();
        $router->delete('/users/{id:int}', [UserController::class, 'destroy']);
        $router->get('/users', [UserController::class, 'index'])->summary('List the users')->mcp();
        $router->post('/orders/{id}/cancel', static fn(int $id): never => throw new AlreadyCancelled($id))->mcp();
    }

    public function testOnlyTheExposedRoutesAreListed(): void
    {
        $result = $this->rpc('tools/list')->json()['result'] ?? null;

        self::assertIsArray($result);
        self::assertSame(['tools'], array_keys($result));
        self::assertSame(
            ['get_v1_users_id', 'post_v1_users', 'get_v1_users', 'post_v1_orders_id_cancel'],
            array_column($this->tools(), 'name'),
        );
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
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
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
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true],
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
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false],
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

    public function testARefusalOfABusinessRuleIsAToolErrorWithItsReason(): void
    {
        $result = $this->rpc('tools/call', ['name' => 'post_v1_orders_id_cancel', 'arguments' => ['id' => 7]])->json();
        $problem = JsonPath::at($result, 'result.structuredContent');

        self::assertTrue(JsonPath::at($result, 'result.isError'));
        self::assertIsArray($problem);
        self::assertSame([409, 'Order 7 is already cancelled.'], [$problem['status'], $problem['detail']]);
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

    /**
     * @param array<string, mixed> $arguments
     */
    #[TestWith([[]])]
    #[TestWith([['name' => '']])]
    #[TestWith([['name' => null]])]
    #[TestWith([['name' => ['lamp']]])]
    public function testAToolCallNeedsTheArgumentsOfItsPath(array $arguments): void
    {
        $required = 'The argument "name" is required: a string or a number, not empty.';

        self::assertSame(
            ['content' => [['type' => 'text', 'text' => $required]], 'isError' => true],
            self::callByName($arguments),
        );
    }

    public function testAToolCallReachesTheRouteOfItsToolOnly(): void
    {
        $other = 'The arguments of get_v1_items_name do not match its path /v1/items/{name}.';

        self::assertSame(
            ['content' => [['type' => 'text', 'text' => $other]], 'isError' => true],
            self::callByName(['name' => 'new']),
        );
    }

    public function testTheArgumentsOfAToolCallReachTheControllerWhole(): void
    {
        self::assertSame(
            ['data' => ['item' => 'a lamp/b']],
            JsonPath::at(self::callByName(['name' => 'a lamp/b']), 'structuredContent'),
        );
    }

    /**
     * The result of a call of the tool of `/v1/items/{name}`, beside routes that are no tools.
     *
     * @param array<string, mixed> $arguments
     */
    private static function callByName(array $arguments): mixed
    {
        $app = new Application(new Container());
        $app->routes(self::nameRoutes(...));
        $params = ['name' => 'get_v1_items_name', 'arguments' => $arguments];
        $call = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => $params];

        return JsonPath::at(new TestClient($app)->post('/mcp', $call)->json(), 'result');
    }

    private static function nameRoutes(Router $router): void
    {
        $router->get('/v1/items/{name}', static fn(string $name): array => ['item' => $name])->mcp();
        $router->get('/v1/items', static fn(): array => ['route' => 'list, not a tool']);
        $router->get('/v1/items/new', static fn(): array => ['route' => 'form, not a tool']);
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

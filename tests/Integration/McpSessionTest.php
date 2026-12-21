<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Closure;
use Orbel\Cache\Cache;
use Orbel\Container\Container;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Session\RequireSession;
use Orbel\Session\Sessions;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\AddHeader;
use Orbel\Tests\Fixtures\CountingCache;
use Orbel\Tests\Fixtures\JsonPath;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;

final class McpSessionTest extends TestCase
{
    private string $directory;

    private TestClient $client;

    private string $token;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-mcp-sessions-' . bin2hex(random_bytes(4));
        [$this->client, $this->token] = self::guarded(new Cache($this->directory), $this->sessionRoutes(...));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testAToolThatRequiresASessionIsOnlyListedWithOne(): void
    {
        $authorized = ['Authorization' => 'Bearer ' . $this->token];

        self::assertSame(['get_public'], $this->tools());
        self::assertSame(['get_public'], $this->tools(['Authorization' => 'Bearer wrong']));
        self::assertSame(['get_public', 'get_me', 'get_own'], $this->tools($authorized));
    }

    public function testCallingAToolThatRequiresASessionWithoutOneIsAnUnknownTool(): void
    {
        $call = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_me']];
        $authorized = ['Authorization' => 'Bearer ' . $this->token];

        self::assertSame(
            ['code' => -32602, 'message' => 'Unknown tool'],
            JsonPath::at($this->client->post('/mcp', $call)->json(), 'error'),
        );
        self::assertSame(
            ['data' => ['user_id' => 7]],
            JsonPath::at($this->client->post('/mcp', $call, $authorized)->json(), 'result.structuredContent'),
        );
    }

    public function testTheSessionIsReadOnceForAllTheToolsOfAGuard(): void
    {
        $cache = new CountingCache();
        [$this->client, $token] = self::guarded($cache, self::threeGuarded(...));

        self::assertSame(['get_a', 'get_b', 'get_c'], $this->tools(['Authorization' => 'Bearer ' . $token]));
        self::assertSame(1, $cache->reads);
    }

    public function testARouteIsOnlyAToolWhenEachOfItsGuardsFindsTheSession(): void
    {
        [$client, $token] = self::guarded(new CountingCache(), self::twoGuards(...));
        $list = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
        $response = $client->post('/mcp', $list, ['Authorization' => 'Bearer ' . $token]);
        // Read without the helper: its array_values() would hide a list of tools that is not a JSON array.
        $tools = JsonPath::at($response->json(), 'result.tools');

        self::assertIsList($tools);
        self::assertCount(1, $tools);
        self::assertSame('get_open', JsonPath::at($tools, '0.name'));
    }

    public function testAnotherMiddlewareOfARouteIsNoGuard(): void
    {
        [$this->client, $token] = self::guarded(new CountingCache(), self::mine(...));

        self::assertSame(['get_mine'], $this->tools(['Authorization' => 'Bearer ' . $token]));
        self::assertSame([], $this->tools());
    }

    public function testEachGuardLooksForTheSessionInItsOwnStore(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes($this->twoStores(...));
        $this->client = new TestClient($app);

        self::assertSame(['get_mine'], $this->tools(['Authorization' => 'Bearer ' . $this->token]));
    }

    /**
     * A client of an application whose sessions are kept in the cache, and the token of a session there.
     *
     * @param Closure(Router): void $routes
     *
     * @return array{TestClient, string}
     */
    private static function guarded(CacheInterface $cache, Closure $routes): array
    {
        $container = new Container();
        $container->instance(CacheInterface::class, $cache);
        $sessions = new Sessions($cache);
        $container->instance(Sessions::class, $sessions);
        $app = new Application($container, new Router(), new VersionPolicy());
        $app->routes($routes);

        return [new TestClient($app), $sessions->start(['user_id' => 7])->token];
    }

    /**
     * A public route, a route guarded by the sessions of the container and one guarded by its own instance.
     */
    private function sessionRoutes(Router $router): void
    {
        $own = new RequireSession(new Sessions(new Cache($this->directory)));
        $router->get('/public', static fn(): array => [])->mcp();
        $router->get('/me', static fn(): array => ['user_id' => 7])->middleware(RequireSession::class)->mcp();
        $router->get('/own', static fn(): array => [])->middleware($own)->mcp();
    }

    private static function threeGuarded(Router $router): void
    {
        foreach (['/a', '/b', '/c'] as $path) {
            $router->get($path, static fn(): array => [])->middleware(RequireSession::class)->mcp();
        }
    }

    /**
     * A route behind the sessions of the container and other sessions, then an open route.
     */
    private static function twoGuards(Router $router): void
    {
        $elsewhere = new RequireSession(new Sessions(new CountingCache()));
        $router->get('/both', static fn(): array => [])->middleware(RequireSession::class, $elsewhere)->mcp();
        $router->get('/open', static fn(): array => [])->mcp();
    }

    private static function mine(Router $router): void
    {
        $router->get('/mine', static fn(): array => [])
            ->middleware(AddHeader::class, new AddHeader(), RequireSession::class)
            ->mcp();
    }

    /**
     * A route guarded by the sessions of the test, after a route guarded by sessions that hold no session: each guard
     * is the first middleware of its route.
     */
    private function twoStores(Router $router): void
    {
        $mine = new RequireSession(new Sessions(new Cache($this->directory)));
        $elsewhere = new RequireSession(new Sessions(new CountingCache()));
        $router->get('/elsewhere-first', static fn(): array => [])->middleware($elsewhere)->mcp();
        $router->get('/mine', static fn(): array => [])->middleware($mine)->mcp();
    }

    /**
     * @param array<string, string> $headers
     *
     * @return list<mixed>
     */
    private function tools(array $headers = []): array
    {
        $response = $this->client->post('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $headers);
        $tools = JsonPath::at($response->json(), 'result.tools');

        return array_values(array_map(static fn(mixed $tool): mixed => JsonPath::at($tool, 'name'), (array) $tools));
    }
}

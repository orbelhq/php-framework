<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Cache\Cache;
use Orbel\Container\Container;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Session\RequireSession;
use Orbel\Session\Sessions;
use Orbel\Testing\TestClient;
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
        $cache = new Cache($this->directory);
        $container = new Container();
        $container->instance(CacheInterface::class, $cache);
        $sessions = new Sessions($cache);
        $container->instance(Sessions::class, $sessions);
        $this->token = $sessions->start(['user_id' => 7])->token;
        $app = new Application($container, new Router(), new VersionPolicy());
        $app->routes(static function (Router $router) use ($sessions): void {
            $router->get('/public', static fn(): array => [])->mcp();
            $router->get('/me', static fn(): array => ['user_id' => 7])->middleware(RequireSession::class)->mcp();
            $router->get('/own', static fn(): array => [])->middleware(new RequireSession($sessions))->mcp();
        });
        $this->client = new TestClient($app);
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
            $this->client->post('/mcp', $call)->json()['error'] ?? null,
        );
        $result = $this->client->post('/mcp', $call, $authorized)->json()['result'] ?? null;

        self::assertIsArray($result);
        self::assertSame(['data' => ['user_id' => 7]], $result['structuredContent'] ?? null);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return list<mixed>
     */
    private function tools(array $headers = []): array
    {
        $response = $this->client->post('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $headers);
        $result = $response->json()['result'] ?? null;
        $tools = is_array($result) && is_array($result['tools'] ?? null) ? $result['tools'] : [];

        $name = static fn(mixed $tool): mixed => is_array($tool) ? $tool['name'] ?? null : null;

        return array_values(array_map($name, $tools));
    }
}

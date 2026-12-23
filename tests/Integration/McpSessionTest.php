<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Foundation\Application;
use Orbel\Routing\Route;
use Orbel\Session\Session;
use Orbel\Session\Sessions;
use Orbel\Tests\Fixtures\AddHeader;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\MemorySessions;
use Orbel\Tests\Fixtures\ToolClient;
use Override;
use PHPUnit\Framework\TestCase;

final class McpSessionTest extends TestCase
{
    private MemorySessions $store;

    private Application $app;

    /** @var array<string, string> the headers of an agent that signed in */
    private array $signedIn;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new MemorySessions();
        $sessions = new Sessions($this->store);
        $this->signedIn = ['Authorization' => 'Bearer ' . $sessions->start('7', ['user_id' => 7])->token];
        $me = static fn(Session $session): array => ['user_id' => $session->values['user_id'] ?? null];
        $this->app = Api::of([
            Route::get('/public', static fn(): array => [])->mcp(),
            Route::get('/me', $me)->requireSession()->mcp(),
            Route::group('/admin')->use(AddHeader::class)->requireSession()->routes([Route::get('', $me)->mcp()]),
        ]);
        $this->app->container->instance(Sessions::class, $sessions);
    }

    public function testAToolThatNeedsASessionIsOnlyListedWithOne(): void
    {
        $everyone = ['get_public'];

        self::assertSame($everyone, self::names(new ToolClient($this->app)));
        self::assertSame($everyone, self::names(new ToolClient($this->app, ['Authorization' => 'Bearer wrong'])));
        self::assertSame(
            ['get_public', 'get_me', 'get_admin'],
            self::names(new ToolClient($this->app, $this->signedIn)),
        );
    }

    public function testWithoutASessionItIsAnUnknownTool(): void
    {
        new ToolClient($this->app)->send('tools/call', ['name' => 'get_me'])
            ->assertJsonPath('error', ['code' => -32602, 'message' => 'Unknown tool']);

        self::assertSame(
            ['data' => ['user_id' => 7]],
            new ToolClient($this->app, $this->signedIn)->call('get_me')['structuredContent'] ?? null,
        );
    }

    public function testTheSessionIsReadOnceForAllTheTools(): void
    {
        $before = count($this->store->reads);
        new ToolClient($this->app, $this->signedIn)->tools();

        // The session, then the mark of its account.
        self::assertCount($before + 2, $this->store->reads);
    }

    /**
     * @return list<string>
     */
    private static function names(ToolClient $agent): array
    {
        return array_keys($agent->tools());
    }
}

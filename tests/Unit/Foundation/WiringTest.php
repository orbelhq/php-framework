<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use LogicException;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Orbel\Routing\Route;
use Orbel\Session\SessionStore;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Refuse;
use PHPUnit\Framework\TestCase;

/**
 * When the objects that answer the requests are built, and what they still see.
 */
final class WiringTest extends TestCase
{
    public function testAServiceThatCannotBeBuiltFailsOnlyWhatNeedsIt(): void
    {
        $app = self::app();
        $app->container->factory(Database::class, static fn(): never => throw new LogicException('No driver.'));
        $app->container->factory(SessionStore::class, static fn(): never => throw new LogicException('No server.'));
        $client = new TestClient($app);

        $client->get('/health')->assertOk();
        $client->get('/open')->assertNoContent();
        $client->get('/ready')->assertStatus(500);
        $client->post('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(500);
    }

    public function testAMiddlewareThatCannotBeBuiltLeavesTheProbes(): void
    {
        $app = self::app()->use(Refuse::class);
        $app->container->factory(Refuse::class, static fn(): never => throw new LogicException('No key.'));
        $client = new TestClient($app);

        $client->get('/health')->assertOk();
        $client->get('/open')->assertStatus(500);
    }

    public function testWhatIsDeclaredAfterARequestCountsForTheNext(): void
    {
        $app = self::app();
        $client = new TestClient($app);
        $client->get('/open')->assertNoContent();
        $client->get('/ready')->assertOk();

        $app->routes([Route::get('/late', static fn(): null => null)])
            ->checks(static fn(): never => throw new LogicException('Down.'));
        $client->get('/late')->assertNoContent();
        $client->get('/ready')->assertStatus(503);

        $app->use(new Refuse(403));
        $client->get('/open')->assertStatus(403);
    }

    private static function app(): Application
    {
        return Api::of([Route::get('/open', static fn(): null => null)->mcp()]);
    }
}

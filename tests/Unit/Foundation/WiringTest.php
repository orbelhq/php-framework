<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use LogicException;
use Orbel\Cache\Counter;
use Orbel\Cache\DatabaseCounter;
use Orbel\Container\Container;
use Orbel\Container\ContainerException;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Orbel\Routing\Route;
use Orbel\Session\DatabaseSessions;
use Orbel\Session\SessionStore;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Tests\Fixtures\Refuse;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * When the objects that answer the requests are built, and what they still see.
 */
final class WiringTest extends TestCase
{
    public function testAServiceThatCannotBeBuiltFailsOnlyWhatNeedsIt(): void
    {
        $app = self::app();
        $app->services([Database::class => static fn(): never => throw new LogicException('No driver.')]);
        $app->services([SessionStore::class => static fn(): never => throw new LogicException('No server.')]);
        $client = new TestClient($app);

        $client->get('/health')->assertOk();
        $client->get('/open')->assertNoContent();
        $client->get('/ready')->assertStatus(500);
        $client->post('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(500);
    }

    public function testAMiddlewareThatCannotBeBuiltLeavesTheProbes(): void
    {
        $app = self::app()->use(Refuse::class);
        $app->services([Refuse::class => static fn(): never => throw new LogicException('No key.')]);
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

    /**
     * @param class-string $class
     */
    #[TestWith([Container::class])]
    #[TestWith([Application::class])]
    public function testTheContainerAndTheApplicationAreNoServices(string $class): void
    {
        $this->expectExceptionObject(new ContainerException(
            $class . ' is no service: name the services that the class uses in its constructor.',
        ));

        self::app()->service($class);
    }

    public function testAServiceIsNotReplacedAfterARequest(): void
    {
        $app = self::app()->services([LoggerInterface::class => new CollectingLogger()]);
        new TestClient($app)->get('/open')->assertNoContent();

        $this->expectExceptionObject(new LogicException(
            LoggerInterface::class . ' is in use: set it before, in bootstrap/ or first in a test.',
        ));
        $app->use(new Refuse(403))->services([LoggerInterface::class => new CollectingLogger()]);
    }

    public function testTheLoggerOfTheProjectCarriesTheIdsWhereverTheContainerGivesIt(): void
    {
        $app = self::app();
        $written = new CollectingLogger();
        $app->services([LoggerInterface::class => $written]);
        $logger = $app->wiring->logger();
        $save = static fn() => $app->service(LoggerInterface::class)->info('Saved');
        $logger->during(['request_id' => 'r1'], $save);

        self::assertSame([['request_id' => 'r1']], $written->contexts);
    }

    public function testThePruneDeletesTheRowsThatOrbelKeepsInTheDatabase(): void
    {
        $app = self::app();
        $app->services([Counter::class => DatabaseCounter::class, SessionStore::class => DatabaseSessions::class]);
        $database = $app->service(Database::class);
        $sessions = $app->service(SessionStore::class);
        $database->runScript('CREATE TABLE sessions (id TEXT PRIMARY KEY, content TEXT, expires_at INTEGER);'
            . 'CREATE TABLE counters (id TEXT PRIMARY KEY, hits INTEGER, expires_at INTEGER);');
        $app->service(Counter::class)->increment('old', 0);
        $sessions->set('old', [], 0);
        $sessions->set('new', [], 60);

        self::assertTrue($app->wiring->pruner()->prune());
        $count = static fn(string $table): int => count($database->select('SELECT id FROM ' . $table));
        self::assertSame([0, 1], [$count('counters'), $count('sessions')]);
    }

    private static function app(): Application
    {
        return Api::of([Route::get('/open', static fn(): null => null)->mcp()]);
    }
}

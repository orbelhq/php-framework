<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Cache\Lock;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\RecordingLock;
use PHPUnit\Framework\TestCase;

/**
 * Servers that share no storage folder register a `Lock` that they all reach: the conditional writes take it.
 */
final class ReplacedLockTest extends TestCase
{
    public function testAConditionalWriteTakesTheLockOfTheContainer(): void
    {
        $lock = new RecordingLock();
        $client = self::client($lock);
        $headers = ['If-Match' => $client->get('/notes/1')->header('ETag')];

        self::assertSame(200, $client->patch('/notes/1', [], $headers)->status());
        self::assertSame(200, $client->patch('/notes/1')->status());
        self::assertSame([hash('xxh128', "/notes/{}\0" . 1)], $lock->names, 'only the write with a condition');
    }

    private static function client(Lock $lock): TestClient
    {
        $container = new Container();
        $container->instance(Lock::class, $lock);
        $app = new Application($container);
        $app->routes(static function (Router $router): void {
            $router->get('/notes/{id}', static fn(int $id): array => ['id' => $id]);
            $router->patch('/notes/{id}', static fn(int $id): array => ['id' => $id]);
        });

        return new TestClient($app);
    }
}

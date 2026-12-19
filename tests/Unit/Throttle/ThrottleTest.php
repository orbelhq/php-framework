<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use Orbel\Cache\Cache;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Throttle\Throttle;
use PHPUnit\Framework\TestCase;

final class ThrottleTest extends TestCase
{
    private Cache $cache;

    protected function setUp(): void
    {
        $this->cache = new Cache(sys_get_temp_dir() . '/orbel-throttle-' . bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        $this->cache->clear();
    }

    public function testRequestsBeyondTheLimitGet429(): void
    {
        $client = $this->client(new Throttle($this->cache, requests: 2, seconds: 3600));

        $first = $client->get('/ping');
        $client->get('/ping');
        $third = $client->get('/ping');

        self::assertSame(200, $first->status());
        self::assertSame('2', $first->header('RateLimit-Limit'));
        self::assertSame('1', $first->header('RateLimit-Remaining'));
        self::assertSame(429, $third->status());
        self::assertSame('0', $third->header('RateLimit-Remaining'));
        self::assertSame($third->header('RateLimit-Reset'), $third->header('Retry-After'));
        self::assertGreaterThan(0, (int) $third->header('Retry-After'));
    }

    public function testEachLimitHasItsOwnCounter(): void
    {
        $this->client(new Throttle($this->cache, requests: 1))->get('/ping');

        self::assertSame(200, $this->client(new Throttle($this->cache, requests: 5))->get('/ping')->status());
    }

    private function client(Throttle $throttle): TestClient
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(static function (Router $router): void {
            $router->get('/ping', static fn(): array => ['pong' => true]);
        });
        $app->middleware($throttle);

        return new TestClient($app);
    }
}

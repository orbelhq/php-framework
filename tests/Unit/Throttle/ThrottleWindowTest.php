<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\ArrayCounter;
use Orbel\Throttle\Throttle;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ThrottleWindowTest extends TestCase
{
    public function testByDefaultSixtyRequestsAreAllowedPerMinute(): void
    {
        [$before, $response, $after] = $this->timed(new Throttle(new ArrayCounter()));

        self::assertSame('60', $response->header('RateLimit-Limit'));
        self::assertSame('59', $response->header('RateLimit-Remaining'));
        self::assertContains(
            (int) $response->header('RateLimit-Reset'),
            array_unique([60 - $before % 60, 60 - $after % 60]),
        );
    }

    public function testTheResetIsTheTimeLeftInTheWindow(): void
    {
        $throttle = new Throttle(new ArrayCounter(), requests: 1, seconds: 3600);
        $client = $this->client($throttle);
        $client->get('/ping');
        $before = time();
        $refused = $client->get('/ping');
        $after = time();

        self::assertSame(429, $refused->status());
        self::assertContains((int) $refused->header('Retry-After'), [3600 - $before % 3600, 3600 - $after % 3600]);
        self::assertSame(
            sprintf('Retry in %s seconds.', $refused->header('Retry-After')),
            $refused->json()['detail'] ?? null,
        );
    }

    /**
     * @return array{int, TestResponse, int}
     */
    private function timed(Throttle $throttle): array
    {
        $client = $this->client($throttle);
        $before = time();
        $response = $client->get('/ping');

        return [$before, $response, time()];
    }

    private function client(Throttle $throttle): TestClient
    {
        $container = new Container();
        $container->instance(LoggerInterface::class, new NullLogger());
        $app = new Application($container, new Router(), new VersionPolicy());
        $app->routes(static function (Router $router): void {
            $router->get('/ping', static fn(): array => ['pong' => true]);
        });
        $app->middleware($throttle);

        return new TestClient($app);
    }
}

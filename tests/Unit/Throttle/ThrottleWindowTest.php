<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\ArrayCache;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Throttle\Throttle;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ThrottleWindowTest extends TestCase
{
    public function testByDefaultSixtyRequestsAreAllowedPerMinute(): void
    {
        [$before, $response, $after] = $this->timed(new Throttle(new ArrayCache()));

        self::assertSame('60', $response->header('RateLimit-Limit'));
        self::assertSame('59', $response->header('RateLimit-Remaining'));
        self::assertContains(
            (int) $response->header('RateLimit-Reset'),
            array_unique([60 - $before % 60, 60 - $after % 60]),
        );
    }

    public function testTheResetIsTheTimeLeftInTheWindow(): void
    {
        $throttle = new Throttle(new ArrayCache(), requests: 1, seconds: 3600);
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

    public function testACountThatIsNotANumberStartsAgainFromZero(): void
    {
        $cache = new class extends ArrayCache {
            public function get(string $key, mixed $default = null): mixed
            {
                return 'not a count';
            }
        };
        $response = $this->client(new Throttle($cache, requests: 5))->get('/ping');

        self::assertSame(200, $response->status());
        self::assertSame('4', $response->header('RateLimit-Remaining'));
    }

    public function testACacheThatCountsSomethingElseAnswers500(): void
    {
        $cache = new class extends ArrayCache {
            public function increment(string $key, int $seconds): mixed
            {
                return $key . $seconds;
            }
        };

        $logger = new CollectingLogger();

        self::assertSame(500, $this->client(new Throttle($cache), $logger)->get('/ping')->status());
        self::assertStringContainsString(
            'RuntimeException: The cache counted something else.',
            $logger->lines[0] ?? '',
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

    private function client(Throttle $throttle, LoggerInterface $logger = new NullLogger()): TestClient
    {
        $container = new Container();
        $container->instance(LoggerInterface::class, $logger);
        $app = new Application($container, new Router(), new VersionPolicy());
        $app->routes(static function (Router $router): void {
            $router->get('/ping', static fn(): array => ['pong' => true]);
        });
        $app->middleware($throttle);

        return new TestClient($app);
    }
}

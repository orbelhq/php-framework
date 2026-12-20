<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use DateInterval;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cache\Cache;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Http\TrustedProxies;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Throttle\Throttle;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;

final class ThrottleTest extends TestCase
{
    private Cache $cache;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-throttle-' . bin2hex(random_bytes(4));
        $this->cache = new Cache($this->directory);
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

    public function testTheAddressesOfOneIpv6NetworkShareACounter(): void
    {
        $throttle = new Throttle($this->cache, requests: 1, seconds: 3600);
        $from = fn(string $address): int => $this->statusOf(
            $throttle,
            new ServerRequest('GET', '/ping', serverParams: ['REMOTE_ADDR' => $address]),
        );

        self::assertSame(200, $from('2001:db8:1:2::1'));
        self::assertSame(429, $from('2001:db8:1:2:ffff::9'));
        self::assertSame(200, $from('2001:db8:1:3::1'));
        self::assertSame(200, $from('203.0.113.9'));
    }

    public function testBehindATrustedProxyEachForwardedClientHasItsOwnCounter(): void
    {
        $throttle = new Throttle($this->cache, 1, 3600, new TrustedProxies('10.0.0.0/8'));
        $from = fn(string $remote, string $forwarded): int => $this->statusOf(
            $throttle,
            new ServerRequest('GET', '/ping', ['X-Forwarded-For' => $forwarded], null, '1.1', [
                'REMOTE_ADDR' => $remote,
            ]),
        );

        self::assertSame(200, $from('10.0.0.1', '198.51.100.1'));
        self::assertSame(200, $from('10.0.0.1', '198.51.100.2'));
        self::assertSame(429, $from('10.0.0.2', '198.51.100.1'));
        self::assertSame(200, $from('203.0.113.9', '198.51.100.3'));
        self::assertSame(429, $from('203.0.113.9', '198.51.100.4'));
    }

    public function testEachLimitHasItsOwnCounter(): void
    {
        $this->client(new Throttle($this->cache, requests: 1))->get('/ping');

        self::assertSame(200, $this->client(new Throttle($this->cache, requests: 5))->get('/ping')->status());
    }

    public function testACacheThatCannotStoreAnswers500(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'orbel-throttle-');
        $client = $this->client(new Throttle(new Cache($file . '/cache')));

        self::assertSame(500, $client->get('/ping')->status());

        unlink($file);
    }

    public function testALockThatCannotBeTakenAnswers500(): void
    {
        $directory = sys_get_temp_dir() . '/orbel-throttle-' . bin2hex(random_bytes(4));
        mkdir($directory . '/cache', 0o700, true);

        foreach (range(0, 255) as $byte) {
            mkdir(sprintf('%s/cache/%02x.lock', $directory, $byte));
        }

        try {
            $throttle = new Throttle(new Cache($directory . '/cache'));
            self::assertSame(500, $this->client($throttle)->get('/ping')->status());
        } finally {
            exec('rm -rf ' . escapeshellarg($directory));
        }
    }

    public function testNoLockFileIsLeftInTheSharedTemporaryFolder(): void
    {
        @unlink(sys_get_temp_dir() . '/orbel-throttle.lock');
        $this->client(new Throttle($this->cache))->get('/ping');

        self::assertFileDoesNotExist(sys_get_temp_dir() . '/orbel-throttle.lock');
    }

    public function testAnotherPsr16CacheCountsWithoutALock(): void
    {
        $cache = new class implements CacheInterface {
            public bool $full = false;

            /** @var array<string, mixed> */
            private array $values = [];

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->values[$key] ?? $default;
            }

            public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
            {
                $this->values[$key] = $value;

                return !$this->full;
            }

            public function delete(string $key): bool
            {
                return true;
            }

            public function clear(): bool
            {
                return true;
            }

            /**
             * @param iterable<string> $keys
             *
             * @return iterable<string, mixed>
             */
            public function getMultiple(iterable $keys, mixed $default = null): iterable
            {
                return [];
            }

            /**
             * @param iterable<mixed, mixed> $values
             */
            public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
            {
                return true;
            }

            /**
             * @param iterable<string> $keys
             */
            public function deleteMultiple(iterable $keys): bool
            {
                return true;
            }

            public function has(string $key): bool
            {
                return false;
            }
        };
        $client = $this->client(new Throttle($cache, requests: 1, seconds: 3600));

        self::assertSame(200, $client->get('/ping')->status());
        self::assertSame(429, $client->get('/ping')->status());

        $cache->full = true;

        self::assertSame(500, $client->get('/ping')->status());
    }

    public function testAnIpv4AddressMappedInIpv6SharesTheCounterOfItsIpv4Form(): void
    {
        $throttle = new Throttle($this->cache, requests: 1, seconds: 3600);
        $from = static fn(string $address): ServerRequest => new ServerRequest(
            'GET',
            '/ping',
            serverParams: ['REMOTE_ADDR' => $address],
        );

        self::assertSame(200, $this->statusOf($throttle, $from('203.0.113.9')));
        self::assertSame(429, $this->statusOf($throttle, $from('::ffff:203.0.113.9')));
        self::assertSame(200, $this->statusOf($throttle, $from('not an address')));
    }

    public function testConcurrentWorkersCannotPassTheLimit(): void
    {
        $workers = array_map(fn(): mixed => $this->worker(), range(1, 20));
        $statuses = array_map(static fn(mixed $worker): string => self::answer($worker), $workers);

        self::assertSame(5, count(array_keys($statuses, '200', true)));
        self::assertSame(15, count(array_keys($statuses, '429', true)));
    }

    /**
     * Starts a PHP process that sends one request through the throttle, for a limit of 5 per hour.
     */
    private function worker(): mixed
    {
        $code = <<<'PHP'
            use Nyholm\Psr7\Response;
            use Nyholm\Psr7\ServerRequest;
            use Orbel\Cache\Cache;
            use Orbel\Throttle\Throttle;
            use Psr\Http\Message\ResponseInterface;
            use Psr\Http\Message\ServerRequestInterface;
            use Psr\Http\Server\RequestHandlerInterface;

            require $argv[1] . '/vendor/autoload.php';
            $handler = new class implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return new Response(200);
                }
            };
            $request = new ServerRequest('GET', '/ping', serverParams: ['REMOTE_ADDR' => '203.0.113.9']);
            $throttle = new Throttle(new Cache($argv[2]), requests: 5, seconds: 3600);
            echo $throttle->process($request, $handler)->getStatusCode();
            PHP;
        $command = [PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $this->directory];
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);

        return [$process, $pipes[1]];
    }

    private static function answer(mixed $worker): string
    {
        self::assertIsArray($worker);
        [$process, $output] = $worker;
        self::assertIsResource($output);
        self::assertIsResource($process);
        $status = (string) stream_get_contents($output);
        proc_close($process);

        return $status;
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

    private function statusOf(Throttle $throttle, ServerRequestInterface $request): int
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };

        return $throttle->process($request, $handler)->getStatusCode();
    }
}

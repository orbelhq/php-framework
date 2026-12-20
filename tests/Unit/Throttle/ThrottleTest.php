<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cache\Cache;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Throttle\Throttle;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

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
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };
        $from = static fn(string $address): int => $throttle->process(
            new ServerRequest('GET', '/ping', serverParams: ['REMOTE_ADDR' => $address]),
            $handler,
        )->getStatusCode();

        self::assertSame(200, $from('2001:db8:1:2::1'));
        self::assertSame(429, $from('2001:db8:1:2:ffff::9'));
        self::assertSame(200, $from('2001:db8:1:3::1'));
        self::assertSame(200, $from('203.0.113.9'));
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
}

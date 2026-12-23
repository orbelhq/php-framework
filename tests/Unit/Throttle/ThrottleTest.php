<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use InvalidArgumentException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cache\Cache;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Http\TrustedProxies;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Throttle\Throttle;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ThrottleTest extends TestCase
{
    /**
     * A PHP process that sends one request through the throttle, for a limit of 5 per hour, and prints its status.
     */
    private const string WORKER = <<<'PHP'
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
        $throttle = new Throttle(new Cache($argv[2]))->allowing(5, 3600);
        echo $throttle->process($request, $handler)->getStatusCode();
        PHP;

    private Cache $cache;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-throttle-' . bin2hex(random_bytes(4));
        $this->cache = new Cache($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    #[TestWith([0, 60])]
    #[TestWith([60, 0])]
    public function testAThrottleNeedsOneRequestInOneSecondAtLeast(int $requests, int $seconds): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            sprintf('A throttle allows 1 request or more in 1 second or more, not %d in %d.', $requests, $seconds),
        ));

        new Throttle($this->cache)->allowing($requests, $seconds);
    }

    public function testOneRequestInOneSecondIsALimit(): void
    {
        $client = $this->client(new Throttle($this->cache)->allowing(1, 1));

        self::assertSame('1', $client->get('/ping')->header('RateLimit-Limit'));
    }

    public function testARequestWithinTheLimitTellsWhatIsLeft(): void
    {
        $first = $this->client(new Throttle($this->cache)->allowing(2, 3600))->get('/ping');

        self::assertSame(200, $first->status());
        self::assertSame('2', $first->header('RateLimit-Limit'));
        self::assertSame('1', $first->header('RateLimit-Remaining'));
    }

    public function testRequestsBeyondTheLimitGet429(): void
    {
        $client = $this->client(new Throttle($this->cache)->allowing(2, 3600));
        $client->get('/ping');
        $client->get('/ping');
        $third = $client->get('/ping');

        self::assertSame(429, $third->status());
        self::assertSame('0', $third->header('RateLimit-Remaining'));
        self::assertSame($third->header('RateLimit-Reset'), $third->header('Retry-After'));
        self::assertGreaterThan(0, (int) $third->header('Retry-After'));
    }

    #[TestWith([2, 9])]
    #[TestWith([9, 2])]
    public function testOfTwoLimitsTheClientReadsTheOneThatItReachesFirst(int $route, int $api): void
    {
        $throttle = new Throttle($this->cache);
        $client = $this->client($throttle->allowing($api, 3600), $throttle->allowing($route, 3600));
        $first = $client->get('/ping');
        $client->get('/ping');
        $third = $client->get('/ping');

        self::assertSame(['2', '1'], [$first->header('RateLimit-Limit'), $first->header('RateLimit-Remaining')]);
        self::assertSame(429, $third->status());
        self::assertSame(['2', '0'], [$third->header('RateLimit-Limit'), $third->header('RateLimit-Remaining')]);
        self::assertSame($third->header('RateLimit-Reset'), $third->header('Retry-After'));
    }

    public function testOfTwoLimitsWithAsMuchLeftTheClientReadsTheOneOfTheRoute(): void
    {
        $limited = static fn(): ResponseInterface => new Response(200, [
            'RateLimit-Limit' => '9',
            'RateLimit-Remaining' => '1',
        ]);
        $app = Api::of([Route::get('/ping', $limited)])->use(new Throttle($this->cache)->allowing(2, 3600));

        self::assertSame('9', new TestClient($app)->get('/ping')->header('RateLimit-Limit'));
    }

    public function testTheAddressesOfOneIpv6NetworkShareACounter(): void
    {
        $throttle = new Throttle($this->cache)->allowing(1, 3600);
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
        $throttle = new Throttle($this->cache, new TrustedProxies('10.0.0.0/8'))->allowing(1, 3600);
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

    public function testAllowingLeavesTheOriginalThrottleAtItsLimit(): void
    {
        $throttle = new Throttle($this->cache);
        $throttle->allowing(1, 3600);
        $client = $this->client($throttle);
        $client->get('/ping');

        self::assertSame(200, $client->get('/ping')->status());
    }

    public function testEachLimitHasItsOwnCounter(): void
    {
        $this->client(new Throttle($this->cache)->allowing(1, 60))->get('/ping');

        self::assertSame(200, $this->client(new Throttle($this->cache)->allowing(5, 60))->get('/ping')->status());
    }

    public function testACacheThatCannotStoreAnswers500(): void
    {
        mkdir($this->directory);
        Files::write($this->directory . '/file', '');
        $client = $this->client(new Throttle(new Cache($this->directory . '/file/cache')));

        self::assertSame(500, $client->get('/ping')->status());
    }

    public function testALockThatCannotBeTakenAnswers500(): void
    {
        mkdir($this->directory . '/locked', 0o700, true);

        foreach (range(0, 255) as $byte) {
            mkdir(sprintf('%s/locked/%02x.lock', $this->directory, $byte));
        }

        $throttle = new Throttle(new Cache($this->directory . '/locked'));

        self::assertSame(500, $this->client($throttle)->get('/ping')->status());
    }

    public function testNoLockFileIsLeftInTheSharedTemporaryFolder(): void
    {
        Files::remove(sys_get_temp_dir() . '/orbel-throttle.lock');
        $this->client(new Throttle($this->cache))->get('/ping');

        self::assertFileDoesNotExist(sys_get_temp_dir() . '/orbel-throttle.lock');
    }

    public function testAnIpv4AddressMappedInIpv6SharesTheCounterOfItsIpv4Form(): void
    {
        $throttle = new Throttle($this->cache)->allowing(1, 3600);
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
     * Starts the worker process.
     */
    private function worker(): mixed
    {
        $command = [PHP_BINARY, '-r', self::WORKER, dirname(__DIR__, 3), $this->directory];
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

    private function client(Throttle $throttle, Throttle ...$ofTheRoute): TestClient
    {
        $route = Route::get('/ping', static fn(): array => ['pong' => true])->use(...$ofTheRoute);
        $app = Api::of([$route])->use($throttle);

        return new TestClient($app);
    }

    private function statusOf(Throttle $throttle, ServerRequestInterface $request): int
    {
        $handler = new class implements RequestHandlerInterface {
            #[Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };

        return $throttle->process($request, $handler)->getStatusCode();
    }
}

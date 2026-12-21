<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use InvalidArgumentException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cache\Cache;
use Orbel\Cache\Counter;
use Orbel\Cache\Entry;
use Orbel\Container\Container;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Http\RequestLog;
use Orbel\Http\TrustedProxies;
use Orbel\Log\Logger;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Session\Sessions;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Tests\Fixtures\ProjectFile;
use Orbel\Tests\Fixtures\TraceMiddleware;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

final class ApplicationServicesTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-app-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', recursive: true);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testTheApplicationSharesItsOwnPartsThroughTheContainer(): void
    {
        $container = new Container();
        $router = new Router();
        $versions = new VersionPolicy();
        $app = new Application($container, $router, $versions);

        self::assertFalse($app->debug);
        self::assertSame($app, $container->get(Application::class));
        self::assertSame($container, $container->get(Container::class));
        self::assertSame($router, $container->get(Router::class));
        self::assertSame($versions, $container->get(VersionPolicy::class));
    }

    public function testOneLoggerServesBothItsClassAndThePsrInterface(): void
    {
        $container = Application::create($this->project)->container;

        self::assertInstanceOf(Logger::class, $container->get(Logger::class));
        self::assertSame($container->get(Logger::class), $container->get(LoggerInterface::class));
    }

    public function testTheCacheOfOrbelCountsForTheThrottle(): void
    {
        $container = Application::create($this->project)->container;

        self::assertSame($container->get(Cache::class), $container->get(Counter::class));
    }

    public function testSessionsLiveInTheCacheThatTheContainerGives(): void
    {
        $container = Application::create($this->project)->container;
        $container->instance(CacheInterface::class, new Cache($this->project . '/other'));
        $sessions = $container->get(Sessions::class);
        self::assertInstanceOf(Sessions::class, $sessions);
        $sessions->start(['user_id' => 7]);

        $files = glob($this->project . '/other/*.cache');

        self::assertIsArray($files);
        self::assertCount(1, $files);
    }

    public function testSessionsLastTwoHoursByDefaultAndReadNoCookie(): void
    {
        $sessions = Application::create($this->project)->container->get(Sessions::class);
        self::assertInstanceOf(Sessions::class, $sessions);
        self::assertFalse($sessions->cookies);
        $this->assertSessionLasts(7200, $sessions);
    }

    public function testSessionsFollowTheEnvironment(): void
    {
        file_put_contents($this->project . '/.env', "SESSION_LIFETIME=60\nSESSION_COOKIE=true\n");
        $sessions = Application::create($this->project)->container->get(Sessions::class);
        self::assertInstanceOf(Sessions::class, $sessions);
        self::assertTrue($sessions->cookies);
        $this->assertSessionLasts(60, $sessions);
    }

    #[TestWith(['0'])]
    #[TestWith(['-5'])]
    public function testASessionLifetimeBelowOneSecondStopsTheApplication(string $lifetime): void
    {
        file_put_contents($this->project . '/.env', "SESSION_LIFETIME={$lifetime}\n");

        $this->expectExceptionObject(
            new InvalidArgumentException(sprintf('SESSION_LIFETIME must be 1 second or more, not %d.', $lifetime)),
        );

        Application::create($this->project);
    }

    public function testAStoragePathThatClimbsOutStopsTheApplication(): void
    {
        file_put_contents($this->project . '/.env', "STORAGE_PATH=../shared\n");

        $this->expectExceptionObject(
            new InvalidArgumentException('STORAGE_PATH must be a path of this machine, not "../shared".'),
        );

        Application::create($this->project);
    }

    public function testASessionLifetimeOfOneSecondIsAccepted(): void
    {
        file_put_contents($this->project . '/.env', "SESSION_LIFETIME=1\n");
        $sessions = Application::create($this->project)->container->get(Sessions::class);
        self::assertInstanceOf(Sessions::class, $sessions);
        $this->assertSessionLasts(1, $sessions);
    }

    public function testTrustedProxiesAreReadFromTheEnvironment(): void
    {
        file_put_contents($this->project . '/.env', "TRUSTED_PROXIES=10.0.0.0/8\n");
        $proxies = Application::create($this->project)->container->get(TrustedProxies::class);
        self::assertInstanceOf(TrustedProxies::class, $proxies);
        $request = new ServerRequest(
            'GET',
            '/',
            ['X-Forwarded-For' => '203.0.113.5'],
            serverParams: ['REMOTE_ADDR' => '10.0.0.1'],
        );

        self::assertSame('203.0.113.5', $proxies->clientIp($request));
    }

    public function testRoutesCanBeLoadedFromAnotherFolder(): void
    {
        mkdir($this->project . '/extra');
        file_put_contents(
            $this->project . '/extra/v3.php',
            ProjectFile::routes("\$router->get('/ping', static fn(): array => []);"),
        );
        $app = Application::create($this->project);
        $app->loadRoutes($this->project . '/extra');

        self::assertSame(200, new TestClient($app)->get('/v3/ping')->status());
    }

    public function testOnlyTheFilesNamedAfterAVersionAreRoutes(): void
    {
        mkdir($this->project . '/extra');
        file_put_contents($this->project . '/extra/v1-draft.php', '<?php return "never loaded";');
        file_put_contents($this->project . '/extra/vnext.php', '<?php return "never loaded";');
        file_put_contents($this->project . '/extra/v1-v3.php', '<?php return "never loaded";');
        file_put_contents($this->project . '/extra/v02.php', '<?php return "never loaded";');

        foreach (['v10', 'v9', 'v2'] as $version) {
            file_put_contents(
                $this->project . "/extra/{$version}.php",
                ProjectFile::routes("\$router->get('/ping', static fn(): array => []);"),
            );
        }

        $app = Application::create($this->project);
        $app->loadRoutes($this->project . '/extra');
        $paths = array_map(static fn(Route $route): string => $route->path, $app->router->routes);

        self::assertSame(['/v2/ping', '/v9/ping', '/v10/ping'], $paths);
    }

    public function testMiddlewaresAddedInSeveralCallsRunInTheOrderTheyWereAdded(): void
    {
        $app = $this->appWithPing();
        $app->middleware(new TraceMiddleware('first'));
        $app->middleware(new TraceMiddleware('second'), new TraceMiddleware('third'));

        self::assertSame(
            'third, second, first',
            new TestClient($app)->get('/v1/ping')->header('X-Trace'),
        );
    }

    public function testTheRequestLogGivesTheDurationInMilliseconds(): void
    {
        $app = $this->appWithPing();
        $logger = new CollectingLogger();
        $app->log(new RequestLog($logger));
        new TestClient($app)->get('/v1/ping');

        self::assertCount(1, $logger->lines);
        self::assertSame(1, preg_match('#^info GET /v1/ping 200 (\d+\.\d) ms \S+$#', $logger->lines[0], $match));
        self::assertLessThan(5000.0, (float) ($match[1] ?? 'INF'));
    }

    public function testAnErrorOutsideTheRoutesIsReportedToTheLogger(): void
    {
        $app = $this->appWithPing();
        $logger = new CollectingLogger();
        $app->container->instance(LoggerInterface::class, $logger);
        $app->middleware(new class implements MiddlewareInterface {
            #[Override]
            public function process(
                \Psr\Http\Message\ServerRequestInterface $request,
                \Psr\Http\Server\RequestHandlerInterface $handler,
            ): \Psr\Http\Message\ResponseInterface {
                throw new RuntimeException('The middleware broke.');
            }
        });

        self::assertSame(500, new TestClient($app)->get('/v1/ping')->status());
        self::assertCount(1, $logger->lines);
        self::assertStringContainsString('The middleware broke.', $logger->lines[0]);
    }

    public function testAPageThatCouldRunScriptsOfAnotherSiteIsAnErrorReportedToTheLogger(): void
    {
        $app = $this->appWithPing();
        $logger = new CollectingLogger();
        $app->container->instance(LoggerInterface::class, $logger);
        $app->middleware(new class implements MiddlewareInterface {
            #[Override]
            public function process(
                \Psr\Http\Message\ServerRequestInterface $request,
                \Psr\Http\Server\RequestHandlerInterface $handler,
            ): \Psr\Http\Message\ResponseInterface {
                return $handler->handle($request)
                    ->withHeader('Content-Type', 'text/html')
                    ->withHeader('Content-Security-Policy', 'script-src https://cdn.example.com');
            }
        });

        $response = new TestClient($app)->get('/v1/ping');

        self::assertSame(500, $response->status());
        self::assertNotSame('', $response->header('X-Request-Id'));
        self::assertSame("default-src 'none'; frame-ancestors 'none'", $response->header('Content-Security-Policy'));
        self::assertStringContainsString('runs only its own scripts', $logger->lines[0] ?? '');
    }

    private function appWithPing(): Application
    {
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes("\$router->get('/ping', static fn(): array => []);"),
        );

        return Application::create($this->project);
    }

    private function assertSessionLasts(int $seconds, Sessions $sessions): void
    {
        $before = time();
        $sessions->start(['user' => 1]);
        $after = time();
        $files = glob($this->project . '/storage/cache/*.cache');
        self::assertIsArray($files);
        self::assertCount(1, $files);
        $entry = Entry::decode((string) file_get_contents($files[0]));
        self::assertNotNull($entry);

        self::assertGreaterThanOrEqual($before + $seconds, $entry->expires);
        self::assertLessThanOrEqual($after + $seconds, $entry->expires);
    }
}

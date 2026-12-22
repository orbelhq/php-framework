<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Closure;
use Nyholm\Psr7\ServerRequest;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Tests\Fixtures\CollectingLogger;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A PHP warning of a route is an error of the request, wherever the application runs: a worker, a test, `/mcp`.
 */
final class ApplicationErrorsTest extends TestCase
{
    private int $level;

    #[Override]
    protected function setUp(): void
    {
        $this->level = error_reporting(E_ALL);
    }

    #[Override]
    protected function tearDown(): void
    {
        error_reporting($this->level);
    }

    public function testAWarningOfARouteAnswers500AndIsLogged(): void
    {
        $logger = new CollectingLogger();
        $warn = static fn(): array => ['warned' => trigger_error('Undefined key', E_USER_WARNING)];

        $response = self::app($logger, $warn)->handle(new ServerRequest('GET', '/route'));

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(['error Request failed: {error}'], $logger->lines);
    }

    public function testADeprecationOfARouteIsLoggedAndTheRouteAnswers(): void
    {
        $logger = new CollectingLogger();
        $deprecated = static fn(): array => ['deprecated' => trigger_error('Old call', E_USER_DEPRECATED)];

        $response = self::app($logger, $deprecated)->handle(new ServerRequest('GET', '/route'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['notice Deprecated: {message} in {file}:{line}'], $logger->lines);
    }

    public function testTheHandlerOfTheErrorsIsBackAfterTheRequest(): void
    {
        $mine = static fn(): bool => true;
        set_error_handler($mine);
        self::app(new CollectingLogger(), static fn(): array => [])->handle(new ServerRequest('GET', '/route'));

        self::assertSame($mine, set_error_handler(null));
        restore_error_handler();
        restore_error_handler();
    }

    private static function app(LoggerInterface $logger, Closure $route): Application
    {
        $container = new Container();
        $container->instance(Env::class, new Env([]));
        $container->instance(LoggerInterface::class, $logger);
        $app = new Application($container);
        $app->router->get('/route', $route);

        return $app;
    }
}

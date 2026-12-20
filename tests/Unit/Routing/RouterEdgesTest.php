<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cors\Cors;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Session\RequireSession;
use Orbel\Throttle\Throttle;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The edges of the router: nested groups, the routes of a resource and the versions read from a header.
 */
final class RouterEdgesTest extends TestCase
{
    public function testNestedGroupsAddTheirPrefixesInOrderThenEnd(): void
    {
        $router = new Router();
        $router->version(1, static function (Router $router): void {
            $router->group('/shop/', static function (Router $router): void {
                $router->group('admin', static function (Router $router): void {
                    $router->get('users', static fn(): null => null);
                });
                $router->get('carts', static fn(): null => null);
            });
        });
        $router->get('health', static fn(): null => null);

        self::assertSame(['/v1/shop/admin/users', '/v1/shop/carts', '/health'], self::paths($router));
    }

    public function testAGroupEndsEvenWhenItsRoutesFail(): void
    {
        $router = new Router();

        try {
            $router->version(1, static function (Router $router): void {
                $router->group('admin', static fn(): never => throw new RuntimeException('typo'));
            });
        } catch (RuntimeException) {
            $router->get('health', static fn(): null => null);
        }

        self::assertSame(['/health'], self::paths($router));
        self::assertNull($router->routes()[0]->getVersion());
    }

    public function testAFailedGroupGivesBackThePrefixOfItsVersion(): void
    {
        $router = new Router();
        $router->version(1, static function (Router $router): void {
            try {
                $router->group('admin', static fn(): never => throw new RuntimeException('typo'));
            } catch (RuntimeException) {
                $router->get('health', static fn(): null => null);
            }
        });

        self::assertSame(['/v1/health'], self::paths($router));
    }

    public function testMiddlewaresAddUpInTheOrderTheyAreGiven(): void
    {
        $route = (new Router())->get('health', static fn(): null => null)
            ->middleware(Cors::class, RequireSession::class)
            ->middleware(Throttle::class);

        self::assertSame([Cors::class, RequireSession::class, Throttle::class], $route->getMiddleware());
    }

    public function testAResourceNamesEachRouteAndIgnoresUnknownActions(): void
    {
        $router = new Router();
        $actions = ['index', 'show', 'store', 'update', 'destroy', 'x'];
        $router->resource('books', ['title' => 'required|string'], $actions);

        self::assertSame(
            ['List books', 'Show one of books', 'Create in books', 'Update in books', 'Delete from books'],
            array_map(static fn(Route $route): string => $route->getSummary(), $router->routes()),
        );
    }

    public function testAToolIsNamedInLowerCase(): void
    {
        $router = new Router();
        $route = $router->get('/Books/{id:int}', static fn(): null => null);

        self::assertSame('get_books_id', $route->getToolName());
    }

    public function testAVersionHeaderIsANumberWithAnOptionalV(): void
    {
        $policy = new VersionPolicy();
        $path = static fn(string $path, string $header): string => $policy
            ->resolve(new ServerRequest('GET', $path, ['Accept-Version' => $header]))
            ->getUri()->getPath();

        self::assertSame('/v2/users', $path('/users', 'v2'));
        self::assertSame('/v2/users', $path('/users', '02'));
        self::assertSame('/users', $path('/users', 'two'));
        self::assertSame('/v1/users', $path('/v1/users', '2'));
        self::assertSame('/v2/api/v1/users', $path('/api/v1/users', '2'));
    }

    public function testOnlyAVersionWithADateIsDeprecated(): void
    {
        $policy = new VersionPolicy();
        $policy->deprecateFromConfig(['1' => ['sunset' => '2027-07-01'], 2 => ['deprecation' => '2026-12-19']]);
        $headers = static fn(int $version): array => $policy
            ->decorate(new Response(), $version)->getHeaders();

        self::assertArrayNotHasKey('Deprecation', $headers(1));
        self::assertArrayHasKey('Deprecation', $headers(2));
    }

    /**
     * @return list<string>
     */
    private static function paths(Router $router): array
    {
        return array_map(static fn(Route $route): string => $route->getPath(), $router->routes());
    }
}

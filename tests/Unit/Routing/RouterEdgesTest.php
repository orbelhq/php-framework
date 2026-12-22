<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Nyholm\Psr7\ServerRequest;
use Orbel\Cors\Cors;
use Orbel\Routing\PathPattern;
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
        $router->version(1, self::shop(...));
        $router->get('health', static fn(): null => null);

        self::assertSame(['/v1/shop/admin/users', '/v1/shop/carts', '/health'], self::paths($router));
    }

    public function testAGroupEndsEvenWhenItsRoutesFail(): void
    {
        $router = new Router();

        try {
            $router->version(1, self::failingAdmin(...));
        } catch (RuntimeException) {
            $router->get('health', static fn(): null => null);
        }

        self::assertSame(['/health'], self::paths($router));
        self::assertNull($router->routes[0]->version);
    }

    public function testAFailedGroupGivesBackThePrefixOfItsVersion(): void
    {
        $router = new Router();
        $router->version(1, self::recoveredAdmin(...));

        self::assertSame(['/v1/health'], self::paths($router));
    }

    public function testMiddlewaresAddUpInTheOrderTheyAreGiven(): void
    {
        $route = new Router()->get('health', static fn(): null => null)
            ->middleware(Cors::class, RequireSession::class)
            ->middleware(Throttle::class);

        self::assertSame([Cors::class, RequireSession::class, Throttle::class], $route->middleware);
    }

    public function testAResourceNamesEachRouteAndIgnoresUnknownActions(): void
    {
        $router = new Router();
        $actions = ['index', 'show', 'store', 'update', 'destroy', 'x'];
        $router->resource('books', ['title' => 'required|string'], $actions);

        self::assertSame(
            ['List books', 'Show one of books', 'Create in books', 'Update in books', 'Delete from books'],
            array_map(static fn(Route $route): string => $route->summary, $router->routes),
        );
    }

    public function testAPathIsMatchedAsItIsWritten(): void
    {
        $pattern = new PathPattern('/files/{slug:slug}.v1+zip#{id}');

        self::assertSame(['slug' => 'a-b', 'id' => 7], $pattern->match('/files/a-b.v1+zip#7'));
        self::assertNull($pattern->match('/files/a-bxv11zip#7'));
    }

    public function testAToolIsNamedInLowerCase(): void
    {
        $router = new Router();
        $route = $router->get('/Books/{id:int}', static fn(): null => null);

        self::assertSame('get_books_id', $route->toolName);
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

    /**
     * @return list<string>
     */
    private static function paths(Router $router): array
    {
        return array_map(static fn(Route $route): string => $route->path, $router->routes);
    }

    private static function shop(Router $router): void
    {
        $router->group('/shop/', self::shopRoutes(...));
    }

    private static function shopRoutes(Router $router): void
    {
        $router->group('admin', self::adminRoutes(...));
        $router->get('carts', static fn(): null => null);
    }

    private static function adminRoutes(Router $router): void
    {
        $router->get('users', static fn(): null => null);
    }

    private static function failingAdmin(Router $router): void
    {
        $router->group('admin', static fn(): never => throw new RuntimeException('typo'));
    }

    private static function recoveredAdmin(Router $router): void
    {
        try {
            self::failingAdmin($router);
        } catch (RuntimeException) {
            $router->get('health', static fn(): null => null);
        }
    }
}

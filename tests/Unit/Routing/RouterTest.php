<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use InvalidArgumentException;
use LogicException;
use Orbel\Http\HttpException;
use Orbel\Routing\PathPattern;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testItMatchesStaticAndTypedPaths(): void
    {
        $router = new Router();
        $router->version(2, static function (Router $router): void {
            $router->get('users', static fn(): null => null);
            $router->get('/users/{id:int}/posts/{slug:slug}', static fn(): null => null);
        });

        self::assertSame([], $router->match('GET', '/v2/users/')->parameters);
        $match = $router->match('GET', '/v2/users/42/posts/hello-world');
        self::assertSame(['id' => 42, 'slug' => 'hello-world'], $match->parameters);
        self::assertSame(2, $match->route->version);
    }

    public function testARouteDeclaredTwiceIsAnError(): void
    {
        $router = new Router();
        $router->get('/users/{id}', static fn(): array => []);
        $router->post('/users/{id}', static fn(): array => []);

        $this->expectExceptionObject(new LogicException('The route GET /users/{id} is declared twice.'));
        $router->get('/users/{id}', static fn(): array => []);
    }

    public function testHeadUsesGetRoutes(): void
    {
        $router = new Router();
        $router->get('/health', static fn(): null => null);

        self::assertSame('GET', $router->match('HEAD', '/health')->route->method);
    }

    public function testItThrows404ForUnknownPaths(): void
    {
        $this->expectExceptionObject(new HttpException(404, 'No route matches "/nope".'));

        new Router()->match('GET', '/nope');
    }

    public function testGroupsAddAPrefix(): void
    {
        $router = new Router();
        $router->group('admin', static function (Router $router): void {
            $router->post('/users', static fn(): null => null);
        });

        self::assertSame('/admin/users', $router->routes[0]->path);
    }

    public function testAnIntParameterRejectsText(): void
    {
        self::assertNull(new PathPattern('/users/{id:int}')->match('/users/abc'));
    }

    public function testAPathEndsAtItsLastCharacterNotBeforeANewline(): void
    {
        self::assertNull(new PathPattern('/users/{id}')->match("/users/5\n"));
        self::assertNull(new PathPattern('/users')->match("/users\n"));
        self::assertFalse(new VersionPolicy()->isVersioned("/v1\n"));
        self::assertTrue(new VersionPolicy()->isVersioned('/v1'));
    }

    public function testAStringParameterIsDecodedOnceAndAnIntegerMustFit(): void
    {
        self::assertSame(['name' => 'a b/c'], new PathPattern('/files/{name}')->match('/files/a%20b%2Fc'));
        self::assertSame(['name' => '%41'], new PathPattern('/files/{name}')->match('/files/%2541'));
        self::assertNull(new PathPattern('/files/{name}')->match('/files/%FF'));
        self::assertNull(new PathPattern('/files/{name}')->match('/files/a%00b'));
        self::assertNull(new PathPattern('/files/{name}')->match('/files/a%0Ab'));
        self::assertNull(new PathPattern('/users/{id}')->match('/users/99999999999999999999'));
        self::assertSame(['id' => PHP_INT_MAX], new PathPattern('/users/{id}')->match('/users/09223372036854775807'));
        self::assertSame(['id' => 7], new PathPattern('/users/{id}')->match('/users/007'));
    }

    public function testIdParametersAreIntegersByDefault(): void
    {
        self::assertSame(['user_id' => 7, 'id' => 3], new PathPattern('/users/{user_id}/posts/{id}')
            ->match('/users/7/posts/3'));
        self::assertNull(new PathPattern('/users/{id}')->match('/users/abc'));
        self::assertSame(['name' => 'ada'], new PathPattern('/users/{name}')->match('/users/ada'));
    }

    public function testUnknownParameterTypesFailFast(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PathPattern('/users/{id:float}');
    }

    public function testAResourceExposesOnlyTheChosenActionsAsMcpTools(): void
    {
        $router = new Router();
        $router->version(1, static function (Router $router): void {
            $router->resource('products', ['name' => 'required|string'])->mcp(['index', 'show']);
        });
        $tools = array_map(
            static fn(Route $route): string => $route->toolName,
            array_filter($router->routes, static fn(Route $route): bool => $route->mcp),
        );

        self::assertSame(['get_v1_products', 'get_v1_products_id'], array_values($tools));
    }

    /**
     * @param list<string> $columns
     */
    #[TestWith(['users', ['email', 'login']])]
    #[TestWith(['posts', ['slug']])]
    #[TestWith(['notes', []])]
    public function testTheUniqueColumnsOfATableComeFromTheRulesOfEveryRoute(string $table, array $columns): void
    {
        $router = new Router();
        $router->resource('users', ['email' => 'required|email|unique:users', 'name' => 'string']);
        $router->post('/join', static fn(): null => null)
            ->rules(['login' => 'required | unique:users,x', 'slug' => 'unique:posts', 'email' => 'email']);

        self::assertSame($columns, $router->unique($table));
    }
}

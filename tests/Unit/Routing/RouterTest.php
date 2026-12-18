<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use InvalidArgumentException;
use Orbel\Http\HttpException;
use Orbel\Routing\PathPattern;
use Orbel\Routing\Router;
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
        self::assertSame(2, $match->route->version());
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

        (new Router())->match('GET', '/nope');
    }

    public function testGroupsAddAPrefix(): void
    {
        $router = new Router();
        $router->group('admin', static function (Router $router): void {
            $router->post('/users', static fn(): null => null);
        });

        self::assertSame('/admin/users', $router->routes()[0]->path());
    }

    public function testAnIntParameterRejectsText(): void
    {
        self::assertNull((new PathPattern('/users/{id:int}'))->match('/users/abc'));
    }

    public function testUnknownParameterTypesFailFast(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PathPattern('/users/{id:float}');
    }
}

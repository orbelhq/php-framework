<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\DecimalIdResource;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CreatedLocationTest extends TestCase
{
    public function testACreationWhoseIdIsNotAnIntegerOrAStringHasNoLocation(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(self::routes(...));
        $response = new TestClient($app)->post('/measures', []);

        self::assertSame([201, ''], [$response->status(), $response->header('Location')]);
    }

    public function testTheLocationOfARowEncodesItsId(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(self::routes(...));
        $response = new TestClient($app)->post('/files', []);

        self::assertSame([201, '/files/a%20b%2Fc'], [$response->status(), $response->header('Location')]);
    }

    public function testAListHasNoLocation(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(self::routes(...));
        self::assertSame('', new TestClient($app)->post('/lists', [])->header('Location'));
    }

    private static function routes(Router $router): void
    {
        $router->post('/measures', static fn(): DecimalIdResource => DecimalIdResource::make(new stdClass()));
        $router->post('/files', static fn(): array => ['id' => 'a b/c']);
        $router->post('/lists', static fn(): array => [['id' => 1]]);
    }
}

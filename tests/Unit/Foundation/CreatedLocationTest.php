<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\DecimalIdResource;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CreatedLocationTest extends TestCase
{
    public function testACreationWhoseIdIsNotAnIntegerOrAStringHasNoLocation(): void
    {
        self::assertSame([201, ''], self::created('/measures'));
    }

    public function testTheLocationOfARowEncodesItsId(): void
    {
        self::assertSame([201, '/files/a%20b%2Fc'], self::created('/files'));
    }

    public function testAListHasNoLocation(): void
    {
        self::assertSame([201, ''], self::created('/lists'));
    }

    public function testAnActionWithoutAShowRouteHasNoLocation(): void
    {
        self::assertSame([201, ''], self::created('/orders/1/cancel'));
        self::assertSame([201, ''], self::created('/notes'));
    }

    public function testANestedCreationHasTheLocationOfItsShowRoute(): void
    {
        self::assertSame([201, '/users/1/posts/7'], self::created('/users/1/posts'));
    }

    public function testAnIdThatTheShowRouteDoesNotTakeHasNoLocation(): void
    {
        self::assertSame([201, ''], self::created('/tags'));
    }

    /**
     * @return array{int, string} the status and the `Location` of a `POST` to the path
     */
    private static function created(string $path): array
    {
        $app = new Application(new Container());
        $app->routes(self::routes(...));
        $response = new TestClient($app)->post($path, []);

        return [$response->status(), $response->header('Location')];
    }

    private static function routes(Router $router): void
    {
        $router->post('/measures', static fn(): DecimalIdResource => DecimalIdResource::make(new stdClass()));
        $router->post('/files', static fn(): array => ['id' => 'a b/c']);
        $router->get('/files/{name}', static fn(): array => []);
        $router->post('/lists', static fn(): array => [['id' => 1]]);
        $router->post('/tags', static fn(): array => ['id' => 'new']);
        $router->get('/tags/{id:int}', static fn(): array => []);
        self::nested($router);
    }

    /**
     * Routes under a member, and the actions of a member: a show route answers some of them.
     */
    private static function nested(Router $router): void
    {
        $router->post('/orders/{id:int}/cancel', static fn(): array => ['id' => 1]);
        $router->post('/notes', static fn(): array => ['id' => 2]);
        $router->patch('/notes/{id:int}', static fn(): array => []);
        $router->delete('/notes/{id:int}', static fn(): array => []);
        $router->post('/users/{user_id:int}/posts', static fn(): array => ['id' => 7]);
        $router->get('/users/{user_id:int}/posts/{id:int}', static fn(): array => []);
    }
}

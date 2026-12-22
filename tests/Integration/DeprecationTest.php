<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use DateTimeImmutable;
use Orbel\Container\Container;
use Orbel\Cors\Cors;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\BreakingMiddleware;
use Orbel\Tests\Fixtures\Refuse;
use Orbel\Tests\Fixtures\UserController;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Every response of a deprecated version says so (RFC 9745, RFC 8594): its errors, and its paths that no route
 * matches, too.
 */
final class DeprecationTest extends TestCase
{
    private const string DEPRECATION = '@1798761600';

    private const string SUNSET = 'Thu, 01 Jul 2027 00:00:00 GMT';

    #[TestWith(['GET', '/v1/users/1', 200])]
    #[TestWith(['HEAD', '/v1/users/1', 200])]
    #[TestWith(['GET', '/v1/nope', 404])]
    #[TestWith(['PUT', '/v1/users/1', 405])]
    #[TestWith(['POST', '/v1/users', 422])]
    #[TestWith(['GET', '/v1/users?page=0', 400])]
    #[TestWith(['GET', '/v1/private', 401])]
    #[TestWith(['GET', '/v1/boom', 500])]
    #[TestWith(['OPTIONS', '/v1/users', 204])]
    public function testEveryResponseOfADeprecatedVersionSaysSo(string $method, string $path, int $status): void
    {
        $response = self::client()->request($method, $path, $method === 'POST' ? [] : null);

        self::assertSame($status, $response->status());
        self::assertAnnounced($response);
    }

    public function testAVersionOfTheAcceptVersionHeaderSaysSo(): void
    {
        $client = self::client();

        self::assertAnnounced($client->get('/users/1', ['Accept-Version' => '1']));
        self::assertAnnounced($client->get('/nope', ['Accept-Version' => 'v1']));
    }

    public function testAnswersOfGlobalMiddlewareSaySo(): void
    {
        $breaking = self::client(new BreakingMiddleware())->get('/v1/users/1');
        $preflight = self::client(new Cors())->request('OPTIONS', '/v1/users', null, [
            'Origin' => 'https://app.example.com',
            'Access-Control-Request-Method' => 'POST',
        ]);

        self::assertSame(500, $breaking->status());
        self::assertAnnounced($breaking);
        self::assertAnnounced($preflight);
    }

    #[TestWith(['/v10/users/1'])]
    #[TestWith(['/v01/users/1'])]
    #[TestWith(['/v1x/users/1'])]
    #[TestWith(['/users/1'])]
    public function testAnyOtherPathSaysNothing(string $path): void
    {
        $response = self::client()->get($path);

        self::assertSame('', $response->header('Deprecation'));
        self::assertSame('', $response->header('Sunset'));
    }

    private static function assertAnnounced(TestResponse $response): void
    {
        self::assertSame(self::DEPRECATION, $response->header('Deprecation'));
        self::assertSame(self::SUNSET, $response->header('Sunset'));
    }

    private static function client(Cors|BreakingMiddleware ...$middleware): TestClient
    {
        $app = new Application(new Container(), debug: false);
        $app->middleware(...$middleware);
        $app->routes(static fn(Router $router) => $router->version(1, self::v1(...)));
        $app->versions->deprecate(
            1,
            new DateTimeImmutable('2027-01-01T00:00:00Z'),
            new DateTimeImmutable('2027-07-01T00:00:00Z'),
        );

        return new TestClient($app);
    }

    private static function v1(Router $router): void
    {
        $router->get('/users', [UserController::class, 'index']);
        $router->get('/users/{id:int}', [UserController::class, 'show']);
        $router->post('/users', [UserController::class, 'store'])->rules(['name' => 'required|string']);
        $router->get('/private', static fn(): array => [])->middleware(new Refuse(401, 'Sign in.'));
        $router->get('/boom', static fn(): never => throw new RuntimeException('A bug.'));
    }
}

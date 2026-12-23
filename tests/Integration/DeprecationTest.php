<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use LogicException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Domain\PageRequest;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Refuse;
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

    #[TestWith(['GET', '/v1/books/1', 200])]
    #[TestWith(['HEAD', '/v1/books/1', 200])]
    #[TestWith(['GET', '/v1/books?page=0', 400])]
    #[TestWith(['GET', '/v1/private', 401])]
    #[TestWith(['GET', '/v1/boom', 500])]
    public function testEveryResponseOfARouteOfADeprecatedVersionSaysSo(string $method, string $path, int $status): void
    {
        $response = self::client()->send(new ServerRequest($method, $path));

        self::assertSame($status, $response->status());
        self::assertAnnounced($response);
    }

    public function testAVersionOfTheAcceptVersionHeaderSaysSo(): void
    {
        self::assertAnnounced(self::client()->get('/books/1', ['Accept-Version' => 'v1']));
    }

    #[TestWith(['/v1/nope'])]
    #[TestWith(['/v10/books/1'])]
    #[TestWith(['/v01/books/1'])]
    #[TestWith(['/v1x/books/1'])]
    #[TestWith(['/books/1'])]
    public function testAnyOtherPathSaysNothing(string $path): void
    {
        $response = self::client()->get($path);

        self::assertSame('', $response->header('Deprecation'));
        self::assertSame('', $response->header('Sunset'));
    }

    public function testTheLinkOfADeprecatedVersionIsOnItsResponses(): void
    {
        $app = Api::with()
            ->version(1, [Route::get('/books', static fn(): array => [])])
            ->deprecate(1, '2027-01-01')
            ->deprecationLink(1, 'https://example.com/v1');

        new TestClient($app)->get('/v1/books')
            ->assertHeader('Link', '<https://example.com/v1>; rel="deprecation"')
            ->assertHeader('Deprecation', self::DEPRECATION);
    }

    public function testAVersionIsDeprecatedBeforeItsLink(): void
    {
        $this->expectExceptionObject(new LogicException('Deprecate the version 1 before its link.'));

        Api::with()->version(1, [])->deprecationLink(1, 'https://example.com/v1');
    }

    private static function assertAnnounced(TestResponse $response): void
    {
        self::assertSame(self::DEPRECATION, $response->header('Deprecation'));
        self::assertSame(self::SUNSET, $response->header('Sunset'));
    }

    private static function client(): TestClient
    {
        return new TestClient(Api::with()->version(1, [
            Route::get('/books', static fn(PageRequest $page): array => ['page' => $page->number]),
            Route::get('/books/{id:int}', static fn(int $id): array => ['id' => $id]),
            Route::get('/private', static fn(): array => [])->use(new Refuse(401, 'Sign in.')),
            Route::get('/boom', static fn(): never => throw new RuntimeException('A bug.')),
        ])->deprecate(1, '2027-01-01', '2027-07-01'));
    }
}

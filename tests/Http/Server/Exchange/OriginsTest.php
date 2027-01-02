<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use InvalidArgumentException;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\Origins;
use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\BookQueries;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OriginsTest extends TestCase
{
    private const string SHOP = 'https://shop.example.com';

    private const array ANSWER = ['ETag' => '"1"', 'X-Request-Id' => '7'];

    private const string READABLE = 'ETag, Location, Retry-After, RateLimit, RateLimit-Policy, X-Request-Id, '
        . 'Content-Disposition, Deprecation, Sunset, Link';

    public function testLetsAWebsiteReadAnAnswerAndTheHeadersOfTheApi(): void
    {
        self::assertSame([
            ...self::ANSWER,
            'Vary' => 'Origin',
            'Access-Control-Allow-Origin' => self::SHOP,
            'Access-Control-Expose-Headers' => self::READABLE,
        ], self::headers([self::SHOP], self::SHOP));
    }

    #[TestDox('Lets "$origin" read nothing')]
    #[TestWith([''])]
    #[TestWith(['null'])]
    #[TestWith(['http://shop.example.com'])]
    #[TestWith(['https://shop.example.com.evil.test'])]
    #[TestWith(['https://evil-shop.example.com'])]
    public function testLetsNoOtherWebsiteReadAnAnswer(string $origin): void
    {
        self::assertSame([...self::ANSWER, 'Vary' => 'Origin'], self::headers([self::SHOP], $origin));
    }

    public function testSaysNothingWhenNoWebsiteIsAllowed(): void
    {
        self::assertSame(self::ANSWER, self::headers([], self::SHOP));
    }

    #[TestDox('Keeps what a middleware says in $name')]
    #[TestWith(['Vary'])]
    #[TestWith(['vary'])]
    public function testKeepsWhatAMiddlewareSaysInVary(string $name): void
    {
        $headers = Origins::of([self::SHOP])->addTo([$name => 'X-Shelf'], self::request(self::SHOP));

        self::assertSame('X-Shelf, Origin', $headers['Vary'] ?? '');
    }

    public function testLetsAWebsiteReadWhatAMiddlewareAdds(): void
    {
        $answer = ['X-Total-Pages' => '7', 'link' => '</v2>', 'Cache-Control' => 'no-store', 'Vary' => 'X-Shelf'];

        $headers = Origins::of([self::SHOP])->addTo($answer, self::request(self::SHOP));

        self::assertSame(self::READABLE . ', X-Total-Pages', $headers['Access-Control-Expose-Headers'] ?? '');
    }

    #[DoesNotPerformAssertions]
    public function testAcceptsAMachineOfADeveloperAndAForeignName(): void
    {
        Origins::of(['http://localhost:5173', 'https://xn--9ca.example']);
    }

    #[TestDox('Refuses the website "$given"')]
    #[TestWith(['shop.example.com'])]
    #[TestWith(['https://shop.example.com/cart'])]
    #[TestWith(['https://shop.example.com/'])]
    #[TestWith(['https://shop.example.com:443'])]
    #[TestWith(['https://Shop.example.com'])]
    #[TestWith(['https://ada@shop.example.com'])]
    #[TestWith(['https://*.example.com'])]
    #[TestWith(['ftp://shop.example.com'])]
    #[TestWith(['null'])]
    #[TestWith(['*'])]
    public function testRefusesAWebsiteThatNoBrowserWrites(string $given): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'ALLOWED_ORIGINS is wrong. Write each website as a browser does, '
            . 'such as https://shop.example.com, with commas between them (P15).',
        );

        Origins::of([self::SHOP, $given]);
    }

    public function testTellsABrowserWhatAnAddressAccepts(): void
    {
        $response = self::ask('/v1/books');

        self::assertSame(204, $response->status);
        self::assertSame([
            'Access-Control-Allow-Methods' => 'POST, GET',
            'Access-Control-Allow-Headers'
                => 'Authorization, Content-Type, Idempotency-Key, If-Match, If-None-Match, X-Request-Id, traceparent, '
                . 'X-Shelf',
            'Access-Control-Max-Age' => '600',
        ], $response->headers);
    }

    public function testAcceptsTheHeadersOfEachRouteOfAnAddress(): void
    {
        $response = self::ask('/v1/books', new Site(static fn(): array => [
            Route::post('/v1/books', AddBook::class, 201)->public()->header('X-Shelf', 'shelf'),
            Route::patch('/v1/books', AddBook::class)->public()->header('X-Place', 'shelf'),
        ]));

        self::assertStringEndsWith(', X-Shelf, X-Place', $response->headers['Access-Control-Allow-Headers'] ?? '');
    }

    public function testHidesARouteWhoseFeatureIsClosed(): void
    {
        $site = new Site(static fn(): array => [
            Route::get('/v1/books', BookQueries::class, 'listBooks')->public(),
            Route::post('/v1/books', AddBook::class, 201)->public()->feature('new-books'),
            Route::post('/v1/new-books', AddBook::class, 201)->public()->feature('new-books'),
        ], TestDatabase::withCrates('sqlite:'));

        self::assertSame('GET', self::ask('/v1/books', $site)->headers['Access-Control-Allow-Methods'] ?? '');
        self::assertSame(404, self::ask('/v1/new-books', $site)->status);
    }

    public function testTellsABrowserThatAnAddressDoesNotExist(): void
    {
        self::assertSame(404, self::ask('/v1/nothing')->status);
    }

    /** @param array<string, string> $headers */
    #[TestWith([['origin' => self::SHOP]], 'no method')]
    #[TestWith([['origin' => 'null', 'access-control-request-method' => 'GET']], 'another website')]
    public function testAnswersToAnotherQuestionAsToAnyMethodThatDoesNotExist(array $headers): void
    {
        self::assertSame(405, self::library()->call('OPTIONS /v1/books', headers: $headers)->status);
    }

    /**
     * @param list<string> $allowed
     * @return array<string, string>
     */
    private static function headers(array $allowed, string $origin): array
    {
        return Origins::of($allowed)->addTo(self::ANSWER, self::request($origin));
    }

    private static function request(string $origin): Request
    {
        return new Request('GET', '/v1/books', ['origin' => $origin], IncomingBody::of(''));
    }

    private static function ask(string $address, ?Site $site = null): OutgoingResponse
    {
        $headers = ['origin' => self::SHOP, 'access-control-request-method' => 'GET'];

        return ($site ?? self::library())->call("OPTIONS {$address}", headers: $headers);
    }

    private static function library(): Site
    {
        return new Site(static fn(): mixed => require __DIR__ . '/../../../Routing/Library/BookRoutes.php');
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Features;

use Orbel\Routing\Features\FeatureState;
use Orbel\Routing\Features\FeatureStore;
use Orbel\Routing\Route;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\AddDraft;
use Orbel\Tests\Routing\Library\BookQueries;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeaturesTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        Reader::ofTheLogs();
    }

    #[TestWith(['off', 404], 'on a server')]
    #[TestWith(['on', 201], 'on the machine of a developer')]
    public function testHidesAnAddressUntilItsFeatureIsOpen(string $state, int $status): void
    {
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201)->public()->feature('new-books');
        $site = new Site($route, TestDatabase::withCrates('sqlite:'), FeatureState::read($state, Guards::of()));

        self::assertSame($status, $site->call('POST /v1/books', '{"title":"Dune"}')->status);
    }

    #[TestWith(['off', '/v1/books/draft'], 'on a server')]
    #[TestWith(['on', '/v1/books/b%201'], 'on the machine of a developer')]
    public function testLetsAnotherActionAnswerUntilAFeatureIsOpen(string $state, string $location): void
    {
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201)
            ->public()
            ->feature('new-books', AddDraft::class);
        $site = new Site($route, TestDatabase::withCrates('sqlite:'), FeatureState::read($state, Guards::of()));

        $response = $site->call('POST /v1/books', '{"title":"Dune"}');

        self::assertSame($location, $response->headers['Location'] ?? '');
    }

    public function testFollowsAChangeInTwoSeconds(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = self::site($base);
        self::assertSame(404, self::statusOf($site));

        self::change($base, 'on');
        usleep(1_100_000);

        self::assertSame(201, self::statusOf($site));
    }

    public function testDoesNotSayThatAClosedAddressExists(): void
    {
        $site = new Site(static fn(): array => [
            Route::get('/v1/books', BookQueries::class, 'listBooks')->public(),
            Route::post('/v1/books', AddBook::class, 201)->public()->feature('new-books'),
        ], TestDatabase::withCrates('sqlite:'));

        $response = $site->call('POST /v1/books', '{"title":"Dune"}');

        self::assertSame([405, 'GET, HEAD'], [$response->status, $response->headers['Allow'] ?? '']);
    }

    public function testOpensAnAddressToAShareOfTheVisitors(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::change($base, '50%');
        $site = self::site($base);

        $status = static fn(int $number): int => self::statusOf($site->from("203.0.113.{$number}"));
        $statuses = array_map($status, range(1, 100));

        self::assertEqualsWithDelta(50, count(array_keys($statuses, 201, true)), 20);
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function callers(): iterable
    {
        yield 'the person that the guard allows' => ['ann', 201, '/v2/books/b%201'];
        yield 'another person' => ['bob', 404, '/v2/books/draft'];
        yield 'nobody' => ['', 404, '/v2/books/draft'];
    }

    #[DataProvider('callers')]
    public function testOpensAnAddressToThoseThatAGuardAllows(string $person, int $status, string $location): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::change($base, 'AnnOnly');
        $routes = static fn(): array => [
            Route::post('/v1/books', AddBook::class, 201)->feature('new-books'),
            Route::post('/v2/books', AddBook::class, 201)->public()->feature('new-books', AddDraft::class),
        ];
        $site = new Site($routes, $base, users: new NamedUsers());
        $headers = ['authorization' => NamedUsers::tokenOf($person)];

        $hidden = $site->call('POST /v1/books', '{"title":"Dune"}', $headers);
        $replaced = $site->call('POST /v2/books', '{"title":"Dune"}', $headers);

        self::assertSame([$status, $location], [$hidden->status, $replaced->headers['Location'] ?? '']);
    }

    private static function site(TestDatabase $base): Site
    {
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201)->public()->feature('new-books');

        return new Site($route, $base);
    }

    private static function statusOf(Site $site): int
    {
        return $site->call('POST /v1/books', '{"title":"Dune"}')->status;
    }

    private static function change(TestDatabase $base, string $state): void
    {
        $store = new FeatureStore($base->transaction, new MovingClock(), Guards::of(AnnOnly::class));
        $store->change('new-books', $state);
    }
}

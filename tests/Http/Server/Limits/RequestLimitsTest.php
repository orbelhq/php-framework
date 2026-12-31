<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Limits;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\MarkChapter;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RequestLimitsTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    public function testRefuseWhatIsOverTheUsualLimit(): void
    {
        $site = self::site(static fn(Route $route): Route => $route);
        self::statuses($site, 5);
        $site->clock->advance('20 seconds');

        $refused = self::add($site, 'Dune');

        self::assertSame([429, 'too_many_requests'], [$refused->status, $refused->errorCode]);
        self::assertSame('40', $refused->headers['Retry-After'] ?? '');
        self::assertSame('"default";a=0;w=40', $refused->headers['RateLimit'] ?? '');
        self::assertStringContainsString('"title":"Too Many Requests"', $refused->content);
    }

    public function testCountASecondCallerApart(): void
    {
        $site = self::site(static fn(Route $route): Route => $route);
        self::statuses($site, 5);

        self::assertSame(201, self::add($site->from('203.0.113.8'), 'Dune')->status);
    }

    public function testCountTheOneWhoDidNotSignIn(): void
    {
        $site = new Site(static fn(): Route => Route::post('/v1/books', AddBook::class, 201), requestsPerMinute: 2);

        self::assertSame([401, 401, 429], self::statuses($site, 3));
    }

    public function testSayTheLimitsAndWhatRemains(): void
    {
        $limits = static fn(Route $route): Route => $route->limit('3 per hour', per: 'ip')->limit('9 per day');

        $headers = self::add(self::site($limits), 'Dune')->headers;

        self::assertSame(
            '"default";q=5;w=60, "3 per hour per ip";q=3;w=3600, "9 per day";q=9;w=86400',
            $headers['RateLimit-Policy'] ?? '',
        );
        self::assertSame(
            '"default";a=4;w=60, "3 per hour per ip";a=2;w=3600, "9 per day";a=8;w=86400',
            $headers['RateLimit'] ?? '',
        );
    }

    public function testDoNotSayWhatRemainsForAField(): void
    {
        $site = self::site(static fn(Route $route): Route => $route->limit('3 per hour', per: ['title', 'ip']));

        $headers = self::add($site, 'Dune')->headers;

        self::assertStringContainsString('"3 per hour per title and ip";q=3', $headers['RateLimit-Policy'] ?? '');
        self::assertSame('"default";a=4;w=60', $headers['RateLimit'] ?? '');
    }

    public function testAreSaidOnARefusalToo(): void
    {
        $site = self::site(static fn(Route $route): Route => $route->limit('3 per hour'));

        $refused = $site->call('POST /v1/books', '{}');

        self::assertSame([422, '"default";a=4;w=60'], [$refused->status, $refused->headers['RateLimit'] ?? '']);
    }

    public function testCountOnlyWhatIsValid(): void
    {
        $site = self::site(static fn(Route $route): Route => $route->limit('1 per hour'));
        $site->call('POST /v1/books', '{}');

        self::assertSame(201, self::add($site, 'Dune')->status);
    }

    public function testCountAFieldForAllTheCallersTogether(): void
    {
        $site = self::site(static fn(Route $route): Route => $route->limit('1 per hour', per: 'title'));

        self::add($site, 'Dune');

        self::assertSame(429, self::add($site->from('203.0.113.8'), ' DUNE')->status);
        self::assertSame(201, self::add($site, 'Emma')->status);
    }

    #[TestWith(['ip'])]
    #[TestWith(['caller'])]
    #[TestWith(['title', 'ip'])]
    public function testDoNotCountAFieldForTheOneWhoIsOverItsOwnLimit(string ...$per): void
    {
        $limits = static fn(Route $route): Route
            => $route->limit('2 per hour', per: 'title')->limit('1 per hour', per: array_values($per));
        $site = self::site($limits);

        self::statuses($site, 4);

        self::assertSame(201, self::add($site->from('203.0.113.8'), 'Dune')->status);
    }

    public function testCountEachRouteApart(): void
    {
        $site = new Site(static fn(): array => [
            Route::post('/v1/books', AddBook::class, 201)->public()->limit('1 per hour'),
            Route::get('/v1/books', BookQueries::class, 'listLoans')->public()->limit('1 per hour'),
            Route::post('/v1/old-books', AddBook::class, 201)->public()->limit('1 per hour'),
        ], TestDatabase::withCrates('sqlite:'));
        $status = static fn(string $request, string $body = ''): int => $site->call($request, $body)->status;

        self::assertSame([201, 200, 201], [
            $status('POST /v1/books', '{"title":"Dune"}'),
            $status('GET /v1/books'),
            $status('POST /v1/old-books', '{"title":"Dune"}'),
        ]);
    }

    #[TestWith(['title', 'ip'])]
    #[TestWith(['ip', 'title'])]
    public function testCountAFieldForEachAddress(string ...$per): void
    {
        $limit = static fn(Route $route): Route => $route->limit('1 per hour', per: array_values($per));
        $site = self::site($limit);

        self::add($site, 'Dune');

        self::assertSame(201, self::add($site->from('203.0.113.8'), 'Dune')->status);
        self::assertSame(429, self::add($site, 'Dune')->status);
    }

    public function testCountTheCallerWhenAFieldIsNotSent(): void
    {
        $site = self::site(static fn(Route $route): Route => $route->limit('1 per hour', per: 'shelf'));

        self::add($site, 'Dune');

        self::assertSame(429, self::add($site, 'Emma')->status);
        self::assertSame(201, self::add($site->from('203.0.113.8'), 'Emma')->status);
    }

    #[TestWith(['bookId'], 'the first value, that is a parameter')]
    #[TestWith(['chapter'], 'the second value, that is a field')]
    public function testCountAValueOfTheAddress(string $name): void
    {
        $path = '/v1/books/{bookId}/chapters/{chapter}/mark';
        $site = new Site(
            static fn(): Route => Route::post($path, MarkChapter::class)->public()->limit('1 per hour', per: $name),
            TestDatabase::withCrates('sqlite:'),
        );
        $mark = static fn(string $address): int
            => $site->call("POST /v1/books/{$address}/mark", '{"note":"Sand"}')->status;

        self::assertSame([200, 429, 200], [
            $mark('b7/chapters/3'),
            $mark($name === 'bookId' ? 'b7/chapters/4' : 'b8/chapters/3'),
            $mark('b9/chapters/9'),
        ]);
    }

    public function testStopAtTheFirstOneThatIsOver(): void
    {
        $site = self::site(static fn(Route $route): Route => $route->limit('1 per hour')->limit('9 per day'));
        self::add($site, 'Dune');
        self::add($site, 'Dune');
        $site->clock->advance('1 hour');

        self::assertStringContainsString('"9 per day";a=7;', self::add($site, 'Dune')->headers['RateLimit'] ?? '');
    }

    public function testSayARefusalInTheLogs(): void
    {
        $site = self::site(static fn(Route $route): Route => $route->limit('1 per hour'));
        self::add($site, 'Dune');
        $logs = Reader::ofTheLogs();

        self::add($site, 'Dune');

        $line = $logs->lines()[0] ?? [];
        self::assertSame(['excess_rate_limit_exceeded', 'warn', '203.0.113.7', '/v1/books'], [
            $line['event.name'] ?? '',
            $line['level'] ?? '',
            $line['client.address'] ?? '',
            $line['http.route'] ?? '',
        ]);
        self::assertArrayNotHasKey('user.id', $line);
    }

    /** @param Closure(Route): Route $limits */
    private static function site(Closure $limits): Site
    {
        $routes = static fn(): Route => $limits(Route::post('/v1/books', AddBook::class, 201)->public());

        return new Site($routes, TestDatabase::withCrates('sqlite:'), requestsPerMinute: 5);
    }

    private static function add(Site $site, string $title): OutgoingResponse
    {
        return $site->call('POST /v1/books', json_encode(['title' => $title], JSON_THROW_ON_ERROR));
    }

    /** @return list<int> */
    private static function statuses(Site $site, int $requests): array
    {
        return array_map(static fn(): int => self::add($site, 'Dune')->status, range(1, $requests));
    }
}

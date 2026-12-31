<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Limits;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\Limits\RateLimiter;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Security\Authentication;
use Orbel\Security\Limits\Counters;
use Orbel\Security\Limits\Servers;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\SignInWithCard;
use Override;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    public function testCountsTheUsersOfOneAddressTogether(): void
    {
        $limiter = self::limiter(TestDatabase::withCrates('sqlite:'));
        $route = self::route()->limit('1 per hour', per: 'ip');
        $limiter->forRequest($route)->countForThisRoute(self::user('ada'), []);

        $this->expectException(Problem::class);

        $limiter->forRequest($route)->countForThisRoute(self::user('tom'), []);
    }

    public function testCountsTwoUsersOfOneAddressApart(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $route = self::route()->limit('1 per hour');
        self::limiter($database)->forRequest($route)->countForThisRoute(self::user('ada'), []);
        self::limiter($database)->forRequest($route)->countForThisRoute(self::user('tom'), []);

        self::assertCount(2, self::names($database));
    }

    public function testSaysWhichUserIsRefused(): void
    {
        $limiter = self::limiter(TestDatabase::withCrates('sqlite:'), 1);
        $limiter->forRequest(self::route())->countForEveryRoute(self::user('ada'));
        $logs = Reader::ofTheLogs();

        try {
            $limiter->forRequest(self::route())->countForEveryRoute(self::user('ada'));
            self::fail('The second request was accepted.');
        } catch (Problem) {
            self::assertSame(['ada'], array_column($logs->lines(), 'user.id'));
        }
    }

    public function testStoresNothingThatTheCallerSent(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $route = self::route()->limit('1 per hour', per: 'phone');

        self::limiter($database)->forRequest($route)->countForThisRoute(self::user('ada'), ['phone' => '+33612345678']);

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', implode('', self::names($database)));
    }

    public function testTakesOnlyThePartOfThisServer(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        new Servers($database->again()->transaction)->refresh();
        apcu_clear_cache();
        new Servers($database->transaction)->refresh();

        $limits = self::limiter($database, 10)->forRequest(self::route());
        $limits->countForEveryRoute(self::user('ada'));

        $headers = $limits->announceOn(new OutgoingResponse(204))->headers;
        self::assertSame('"default";q=5;w=60', $headers['RateLimit-Policy'] ?? '');
    }

    public function testRefusesEverybodyWhenAnAccountIsProtected(): void
    {
        $sessions = static fn(): Route
            => Route::post('/v1/sessions', SignInWithCard::class, 201)->public()->limitSignInAttempts('card');
        $site = new Site($sessions, TestDatabase::withCrates('sqlite:'));
        self::assertSame(201, $site->call('POST /v1/sessions', '{"card":"ada"}')->status);

        foreach (range(1, 100) as $number) {
            $site->from("198.51.100.{$number}")->call('POST /v1/sessions', '{"card":"ada","code":"wrong"}');
        }

        $logs = Reader::ofTheLogs();
        $refused = $site->from('203.0.113.8')->call('POST /v1/sessions', '{"card":"ada"}');

        self::assertSame(
            [429, 'account_protected', '86400'],
            [$refused->status, $refused->errorCode, $refused->headers['Retry-After'] ?? ''],
        );
        self::assertSame(['excess_rate_limit_exceeded'], array_column($logs->lines(), 'event.name'));
        self::assertSame(201, $site->call('POST /v1/sessions', '{"card":"ada"}')->status);
    }

    private static function limiter(TestDatabase $database, int $requestsPerMinute = 600): RateLimiter
    {
        return new RateLimiter(
            Counters::inDatabase($database->transaction),
            $database->transaction,
            $requestsPerMinute,
            100,
        );
    }

    private static function route(): Route
    {
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201);

        return RouteCollector::in($route, 'The test')->routes[0] ?? self::fail();
    }

    private static function user(string $id): Authentication
    {
        return new Authentication(new Caller(new DateTimeImmutable('2026-12-30 10:00:00'), $id, '203.0.113.7'));
    }

    /** @return list<string> */
    private static function names(TestDatabase $database): array
    {
        $rows = $database->readSide->rows(Statement::of('SELECT name FROM rate_limits', []));

        return array_map(static fn(Row $row): string => $row->text('name'), $rows);
    }
}

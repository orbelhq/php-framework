<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Endpoint;

use Orbel\Http\Client\CallTime;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\Endpoint\ActionRunner;
use Orbel\Http\Server\Endpoint\RouteTime;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\RouteTransaction;
use Orbel\Tests\Http\Server\CheckpointSite;
use Orbel\Tests\Http\Server\CrateSite;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Depot\SaveAnywhere;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ActionRunnerTest extends TestCase
{
    private const array KEY = ['idempotency-key' => '01a2bf1d-e9d1-7391-8617-055f7d613e48'];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresNothingOfAnActionThatFailsAfterItSaved(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        $response = CrateSite::on($base)->call('POST /v1/crates', '{"label":"Books","fails":true}');
        self::assertAnswers(500, 'internal', $response);
        self::assertSame([], CrateSite::labels($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChangesTheVersionThatTheCallerRead(string $server): void
    {
        $site = CrateSite::on(TestDatabase::withCrates($server));
        $address = $site->call('POST /v1/crates', '{"label":"Books"}')->headers['Location'] ?? '';

        $changed = $site->call("PATCH {$address}", '{"label":"Toys"}', ['if-match' => '"1"']);

        self::assertSame([200, '"2"'], [$changed->status, $changed->headers['ETag'] ?? '']);
        $late = $site->call("PATCH {$address}", '{"label":"Tools"}', ['if-match' => '"1"']);
        self::assertAnswers(412, 'conflict', $late);
        self::assertAnswers(412, 'conflict', $site->call("DELETE {$address}", headers: ['if-match' => '"1"']));
        $deletion = $site->call("DELETE {$address}", headers: ['if-match' => '"2"']);
        self::assertSame([204, ''], [$deletion->status, $deletion->content]);
    }

    #[TestWith(['', 428, 'version_required'], 'no version')]
    #[TestWith(['3', 422, 'invalid_input'], 'a version without its quotes')]
    #[TestWith(['*', 422, 'invalid_input'], 'any version')]
    public function testAsksForTheVersionThatTheCallerRead(string $version, int $status, string $errorCode): void
    {
        $site = CrateSite::on(TestDatabase::withCrates('sqlite:'));

        $response = $site->call('DELETE /v1/crates/c1', headers: ['if-match' => $version]);
        self::assertAnswers($status, $errorCode, $response);
    }

    /** @param array<string, string> $headers */
    #[TestDox('Counts nothing for $_dataName')]
    #[TestWith(['DELETE', [], 428], 'a missing If-Match')]
    #[TestWith(['DELETE', ['if-match' => '3'], 422], 'a wrong If-Match')]
    #[TestWith(['POST', ['idempotency-key' => 'short'], 422], 'a wrong Idempotency-Key')]
    public function testRefusesAWrongHeaderBeforeTheLimitsOfTheRoute(string $method, array $headers, int $status): void
    {
        apcu_clear_cache();
        $site = new Site(static fn(): array => [
            Route::delete('/v1/calls', SaveAnywhere::class)->public()->limit('1 per hour'),
            Route::post('/v1/calls', SaveAnywhere::class)->public()->limit('1 per hour'),
        ], database: TestDatabase::withCrates('sqlite:'));

        $first = $site->call("{$method} /v1/calls", headers: $headers);
        $second = $site->call("{$method} /v1/calls", headers: $headers);

        self::assertSame([$status, $status], [$first->status, $second->status]);
    }

    public function testCountsNothingForAKeyThatTheProjectDoesNotKeep(): void
    {
        apcu_clear_cache();
        $site = new CheckpointSite();

        $first = $site->post('/v1/limited-checkpoints', headers: self::KEY);
        $second = $site->post('/v1/limited-checkpoints', headers: self::KEY);

        self::assertSame([400, 400], [$first->status, $second->status]);
    }

    #[TestDox('Refuses a key sent to $_dataName')]
    #[TestWith(['/v1/calls'], 'a route outside of a transaction')]
    #[TestWith(['/v1/books/search'], 'a search')]
    public function testRefusesAKeyWhoseAnswerIsNeverKept(string $address): void
    {
        $site = new Site(static fn(): array => [
            Route::post('/v1/calls', SaveAnywhere::class)->public()->outsideTransaction(),
            Route::search('/v1/books', BookQueries::class, 'listBooks')->public(),
        ], database: TestDatabase::withCrates('sqlite:'));

        self::assertAnswers(400, 'idempotency_not_enabled', $site->call("POST {$address}", headers: self::KEY));
    }

    public function testRefusesTheKeyOfASignIn(): void
    {
        $settings = ['IDEMPOTENCY_STORE' => 'database'];
        $site = new WitnessSite('accounts', TestDatabase::empty('sqlite:'), $settings);
        $body = '{"email":"ada@example.com","password":"wrong"}';

        self::assertAnswers(400, 'idempotency_not_enabled', $site->call('POST /v1/sessions', $body, self::KEY));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesBackEachDigitOfANumber(string $server): void
    {
        $site = CrateSite::on(TestDatabase::withCrates($server));
        $crate = $site->call('POST /v1/crates', '{"label":"Books","kilograms":"999999999999.999999"}');
        $address = $crate->headers['Location'] ?? '';

        $read = $site->call("PATCH {$address}", '{"label":"Toys"}', ['if-match' => '"1"']);

        self::assertStringContainsString('"weight":"999999999999.999999"', $read->content);
    }

    public function testRefusesToSaveOutsideATransactionAndDuringARead(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = new Site(static fn(): array => [
            Route::post('/v1/calls', SaveAnywhere::class)->public()->outsideTransaction(),
            Route::get('/v1/calls', SaveAnywhere::class)->public(),
        ], database: $base);

        self::assertAnswers(500, 'internal', $site->call('POST /v1/calls'));
        self::assertAnswers(500, 'internal', $site->call('GET /v1/calls'));
        self::assertSame([], CrateSite::labels($base));
    }

    public function testGivesACallTheTimeOfItsRoute(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $time = new CallTime();
        $transaction = new RouteTransaction($base->transaction, $base->readSide);
        $runner = new ActionRunner($transaction, null, new RouteTime($time), $base->actionFiles);
        $slow = static fn(): Route => Route::get('/v1/books', BookQueries::class, 'listBooks')->timeout('40 seconds');
        $route = RouteCollector::in($slow, 'The test')->routes[0] ?? self::fail('No route.');
        $end = 0;

        $runner->inTime($route, static function () use ($time, &$end): OutgoingResponse {
            $end = $time->end();

            return new OutgoingResponse(204);
        });

        self::assertEqualsWithDelta(39, ($end - hrtime(true)) / 1e9, 0.5);
    }

    private static function assertAnswers(int $status, string $errorCode, OutgoingResponse $response): void
    {
        self::assertSame([$status, $errorCode], [$response->status, $response->errorCode]);
    }
}

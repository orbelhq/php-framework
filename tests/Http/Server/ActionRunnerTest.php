<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Server\Outcome;
use Orbel\Routing\Route;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Depot\SaveAnywhere;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ActionRunnerTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresNothingOfAnActionThatFailsAfterItSaved(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        $outcome = CrateSite::on($base)->call('POST /v1/crates', '{"label":"Books","fails":true}');
        self::assertAnswers(500, 'internal', $outcome);
        self::assertSame([], CrateSite::labels($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChangesTheVersionThatTheCallerRead(string $server): void
    {
        $site = CrateSite::on(TestDatabase::withCrates($server));
        $address = $site->call('POST /v1/crates', '{"label":"Books"}')->response->headers['Location'] ?? '';

        $changed = $site->call("PATCH {$address}", '{"label":"Toys"}', ['if-match' => '"1"']);

        self::assertSame([200, '"2"'], [$changed->response->status, $changed->response->headers['ETag'] ?? '']);
        $late = $site->call("PATCH {$address}", '{"label":"Tools"}', ['if-match' => '"1"']);
        self::assertAnswers(412, 'conflict', $late);
        self::assertAnswers(412, 'conflict', $site->call("DELETE {$address}", headers: ['if-match' => '"1"']));
        $deletion = $site->call("DELETE {$address}", headers: ['if-match' => '"2"']);
        self::assertSame([204, ''], [$deletion->response->status, $deletion->response->content]);
    }

    #[TestWith(['', 428, 'version_required'], 'no version')]
    #[TestWith(['3', 422, 'invalid_input'], 'a version without its quotes')]
    #[TestWith(['*', 422, 'invalid_input'], 'any version')]
    public function testAsksForTheVersionThatTheCallerRead(string $version, int $status, string $errorCode): void
    {
        $site = CrateSite::on(TestDatabase::withCrates('sqlite:'));

        $outcome = $site->call('DELETE /v1/crates/c1', headers: ['if-match' => $version]);
        self::assertAnswers($status, $errorCode, $outcome);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesBackEachDigitOfANumber(string $server): void
    {
        $site = CrateSite::on(TestDatabase::withCrates($server));
        $crate = $site->call('POST /v1/crates', '{"label":"Books","kilograms":"999999999999.999999"}');
        $address = $crate->response->headers['Location'] ?? '';

        $read = $site->call("PATCH {$address}", '{"label":"Toys"}', ['if-match' => '"1"']);

        self::assertStringContainsString('"weight":"999999999999.999999"', $read->response->content);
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

    private static function assertAnswers(int $status, string $errorCode, Outcome $outcome): void
    {
        self::assertSame([$status, $errorCode], [$outcome->response->status, $outcome->response->errorCode]);
    }
}

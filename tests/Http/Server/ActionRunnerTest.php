<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Http\Server\Idempotency;
use Orbel\Http\Server\IdempotencyKey;
use Orbel\Http\Server\Outcome;
use Orbel\Persistence\Row;
use Orbel\Routing\Route;
use Orbel\Security\Encrypter;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Depot\AddCrate;
use Orbel\Tests\Routing\Depot\RelabelCrate;
use Orbel\Tests\Routing\Depot\RemoveCrate;
use Orbel\Tests\Routing\Depot\SaveAnywhere;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ActionRunnerTest extends TestCase
{
    private const string KEY = '01a2bf1d-e9d1-7391-8617-055f7d613e48';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresNothingOfAnActionThatFailsAfterItSaved(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        $outcome = self::site($base)->call('POST /v1/crates', '{"label":"Books","fails":true}');
        self::assertAnswers(500, 'internal', $outcome);
        self::assertSame([], self::labels($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesOnceARequestThatComesTwiceWithItsKey(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $site = self::site($base);

        $first = self::add($site, 'Books');
        $second = self::add($site, 'Books');

        self::assertSame(201, $first->response->status);
        self::assertEquals($first->response, $second->response);
        self::assertSame(['Books'], self::labels($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testForgetsAKeyAfterADay(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $site = self::site($base);
        self::add($site, 'Books');

        $site->clock->advance('24 hours');
        self::add($site, 'Toys');

        self::assertSame(['Books', 'Toys'], self::labels($base));
    }

    public function testNeverShowsAStoredAnswerToWhoReadsTheDatabase(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::add(self::site($base), 'Books');

        $stored = $base->reads()->rows('SELECT key_hash, response FROM idempotency_keys');

        self::assertCount(1, $stored);
        $bytes = static fn(Row $row): string => (string) base64_decode($row->text('response'), true);
        self::assertStringNotContainsString('Books', implode('', array_map($bytes, $stored)));
        self::assertNotContains(self::KEY, array_map(static fn(Row $row): string => $row->text('key_hash'), $stored));
    }

    public function testRefusesAKeyThatAnotherRequestUsed(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = self::site($base);
        self::add($site, 'Books');

        self::assertAnswers(422, 'idempotency_key_reused', self::add($site, 'Toys'));
        self::assertSame(['Books'], self::labels($base));
    }

    public function testDoesNotKeepTheKeyOfARequestThatFailed(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = self::site($base);
        $site->call('POST /v1/crates', '{"label":"Books","fails":true}', ['idempotency-key' => self::KEY]);

        self::assertSame(201, self::add($site, 'Toys')->response->status);
    }

    #[TestWith(['1234567890123456789012345678901', 'idempotency_key_too_short'], 'one character too few')]
    #[TestWith(['a key with spaces, long enough to be right', 'invalid_input'], 'spaces')]
    public function testRefusesAWrongKey(string $key, string $errorCode): void
    {
        $site = self::site(TestDatabase::withCrates('sqlite:'));

        $outcome = $site->call('POST /v1/crates', '{"label":"Books"}', ['idempotency-key' => $key]);
        self::assertAnswers(422, $errorCode, $outcome);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChangesTheVersionThatTheCallerRead(string $server): void
    {
        $site = self::site(TestDatabase::withCrates($server));
        $address = self::add($site, 'Books')->response->headers['Location'] ?? '';

        $changed = $site->call("PATCH {$address}", '{"label":"Toys"}', ['if-match' => '"1"']);

        self::assertSame([200, '"2"'], [$changed->response->status, $changed->response->headers['ETag'] ?? '']);
        $late = $site->call("PATCH {$address}", '{"label":"Tools"}', ['if-match' => '"1"']);
        self::assertAnswers(412, 'conflict', $late);
        self::assertAnswers(412, 'conflict', $site->call("DELETE {$address}", headers: ['if-match' => '"1"']));
        $deletion = $site->call("DELETE {$address}", headers: ['if-match' => '"2"']);
        self::assertSame([204, '', []], array_values((array) $deletion->response));
    }

    #[TestWith(['', 428, 'version_required'], 'no version')]
    #[TestWith(['3', 422, 'invalid_input'], 'a version without its quotes')]
    #[TestWith(['*', 422, 'invalid_input'], 'any version')]
    public function testAsksForTheVersionThatTheCallerRead(string $version, int $status, string $errorCode): void
    {
        $site = self::site(TestDatabase::withCrates('sqlite:'));

        $outcome = $site->call('DELETE /v1/crates/c1', headers: ['if-match' => $version]);
        self::assertAnswers($status, $errorCode, $outcome);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesBackEachDigitOfANumber(string $server): void
    {
        $site = self::site(TestDatabase::withCrates($server));
        $crate = $site->call('POST /v1/crates', '{"label":"Books","kilograms":"999999999999.999999"}');
        $address = $crate->response->headers['Location'] ?? '';

        $read = $site->call("PATCH {$address}", '{"label":"Toys"}', ['if-match' => '"1"']);

        self::assertStringContainsString('"weight":"999999999999.999999"', $read->response->content);
    }

    public function testRefusesAStoredAnswerThatItCannotRead(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = self::site($base);
        self::add($site, 'Books');
        $wrong = new Encrypter(self::KEY, 'orbel idempotency')->encrypt('{"status":"201"}');
        $change = static fn(): int => $base->transaction->execute('UPDATE idempotency_keys SET response = ?', $wrong);
        $base->transaction->run($change);

        self::assertAnswers(500, 'internal', self::add($site, 'Books'));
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
        self::assertSame([], self::labels($base));
    }

    #[TestDox('Takes the old keys away when a new one comes')]
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesTheOldKeysAway(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $site = self::site($base);
        self::add($site, 'Books');
        $site->clock->advance('25 hours');

        $site->call('POST /v1/crates', '{"label":"Toys"}', ['idempotency-key' => strrev(self::KEY)]);

        self::assertCount(1, $base->reads()->rows('SELECT key_hash FROM idempotency_keys'));
    }

    public function testKeepsAKeyUntilADayHasPassed(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = self::site($base);
        $first = self::add($site, 'Books');

        $site->clock->advance('86399 seconds');

        self::assertEquals($first->response, self::add($site, 'Books')->response);
    }

    /** The line of the old key goes away while the action works, as another request can do. */
    public function testKeepsAKeyWhoseOldLineWentAway(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $key = new Request('POST', '/v1/crates', ['idempotency-key' => self::KEY], static fn(): string => '');
        $act = static function () use ($base): Response {
            $base->transaction->execute('DELETE FROM idempotency_keys');

            return new Response(201);
        };
        $idempotency = new Idempotency($base->transaction, new MovingClock());
        $once = static fn(): Response => $idempotency->once(IdempotencyKey::of($key) ?? self::fail(), 'hash', $act);

        $base->transaction->run($once);

        self::assertCount(1, $base->reads()->rows('SELECT key_hash FROM idempotency_keys'));
    }

    #[TestWith([255, 201], 'the longest')]
    #[TestWith([256, 422], 'one character too many')]
    public function testLimitsTheLengthOfAKey(int $length, int $status): void
    {
        $site = self::site(TestDatabase::withCrates('sqlite:'));
        $headers = ['idempotency-key' => str_repeat('k', $length)];

        self::assertSame($status, $site->call('POST /v1/crates', '{"label":"Books"}', $headers)->response->status);
    }

    private static function site(TestDatabase $base): Site
    {
        return new Site(static fn(): array => [
            Route::post('/v1/crates', AddCrate::class, 201)->public()->etag('version'),
            Route::patch('/v1/crates/{crateId}', RelabelCrate::class)->public()->etag('version'),
            Route::delete('/v1/crates/{crateId}', RemoveCrate::class)->public(),
        ], database: $base);
    }

    private static function add(Site $site, string $label): Outcome
    {
        return $site->call('POST /v1/crates', "{\"label\":\"{$label}\"}", ['idempotency-key' => self::KEY]);
    }

    private static function assertAnswers(int $status, string $errorCode, Outcome $outcome): void
    {
        self::assertSame([$status, $errorCode], [$outcome->response->status, $outcome->errorCode]);
    }

    /** @return list<string> */
    private static function labels(TestDatabase $base): array
    {
        $crates = $base->reads()->rows('SELECT label FROM crates ORDER BY label');

        return array_map(static fn(Row $row): string => $row->text('label'), $crates);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Idempotency;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\Idempotency\SqlIdempotency;
use Orbel\Persistence\Row;
use Orbel\Security\Encrypter;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Http\Server\CrateSite;
use Orbel\Tests\Http\Server\KeyOfARequest;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SqlIdempotencyTest extends TestCase
{
    private const string KEY = '01a2bf1d-e9d1-7391-8617-055f7d613e48';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesOnceARequestThatComesTwiceWithItsKey(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $site = CrateSite::on($base);

        $first = self::add($site, 'Books');
        $second = self::add($site, 'Books');

        self::assertSame(201, $first->status);
        self::assertEquals(self::stored($first), self::stored($second));
        self::assertSame(['Books'], CrateSite::labels($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testForgetsAKeyAfterADay(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $site = CrateSite::on($base);
        self::add($site, 'Books');

        $site->clock->advance('24 hours');
        self::add($site, 'Toys');

        self::assertSame(['Books', 'Toys'], CrateSite::labels($base));
    }

    public function testNeverShowsAStoredAnswerToWhoReadsTheDatabase(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::add(CrateSite::on($base), 'Books');

        $stored = $base->reads()->rows('SELECT key_hash, response FROM idempotency_keys');

        self::assertCount(1, $stored);
        $bytes = static fn(Row $row): string => (string) base64_decode($row->text('response'), true);
        self::assertStringNotContainsString('Books', implode('', array_map($bytes, $stored)));
        self::assertNotContains(self::KEY, array_map(static fn(Row $row): string => $row->text('key_hash'), $stored));
    }

    public function testRefusesAKeyThatAnotherRequestUsed(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = CrateSite::on($base);
        self::add($site, 'Books');

        self::assertAnswers(422, 'idempotency_key_reused', self::add($site, 'Toys'));
        self::assertSame(['Books'], CrateSite::labels($base));
    }

    public function testDoesNotKeepTheKeyOfARequestThatFailed(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = CrateSite::on($base);
        $site->call('POST /v1/crates', '{"label":"Books","fails":true}', ['idempotency-key' => self::KEY]);

        self::assertSame(201, self::add($site, 'Toys')->status);
    }

    #[TestWith(['1234567890123456789012345678901', 'idempotency_key_too_short'], 'one character too few')]
    #[TestWith(['a key with spaces, long enough to be right', 'invalid_input'], 'spaces')]
    public function testRefusesAWrongKey(string $key, string $errorCode): void
    {
        $site = CrateSite::on(TestDatabase::withCrates('sqlite:'));

        $response = $site->call('POST /v1/crates', '{"label":"Books"}', ['idempotency-key' => $key]);
        self::assertAnswers(422, $errorCode, $response);
    }

    public function testRefusesAStoredAnswerThatItCannotRead(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = CrateSite::on($base);
        self::add($site, 'Books');
        $wrong = new Encrypter(self::KEY, 'orbel idempotency')->encrypt('{"status":"201"}');
        $change = static fn(): int => $base->transaction->execute('UPDATE idempotency_keys SET response = ?', $wrong);
        $base->transaction->run($change);

        self::assertAnswers(500, 'internal', self::add($site, 'Books'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesTheOldKeysAway(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $site = CrateSite::on($base);
        self::add($site, 'Books');
        $old = $base->hoursAgo(25);
        self::changeKeys($base, "SET used_at = '{$old}'");
        $site->call('POST /v1/crates', '{"label":"Toys"}', ['idempotency-key' => strrev(self::KEY)]);
        self::changeKeys($base, "SET used_at = '{$base->hoursAgo(23)}' WHERE used_at <> '{$old}'");

        SqlIdempotency::oldRows()->removeBatch($base->transaction);

        self::assertCount(1, $base->reads()->rows('SELECT key_hash FROM idempotency_keys'));
    }

    public function testKeepsAKeyUntilADayHasPassed(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = CrateSite::on($base);
        $first = self::add($site, 'Books');

        $site->clock->advance('86399 seconds');

        self::assertEquals(self::stored($first), self::stored(self::add($site, 'Books')));
    }

    /** The line of the old key goes away while the action works, as another request can do. */
    public function testKeepsAKeyWhoseOldLineWentAway(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $act = static function () use ($base): OutgoingResponse {
            $base->transaction->execute('DELETE FROM idempotency_keys');

            return new OutgoingResponse(201);
        };
        $idempotency = new SqlIdempotency($base->transaction, new MovingClock());

        $idempotency->once(KeyOfARequest::to('/v1/crates', self::KEY), $base->transaction->run(...), $act);

        self::assertCount(1, $base->reads()->rows('SELECT key_hash FROM idempotency_keys'));
    }

    #[TestWith([255, 201], 'the longest')]
    #[TestWith([256, 422], 'one character too many')]
    public function testLimitsTheLengthOfAKey(int $length, int $status): void
    {
        $site = CrateSite::on(TestDatabase::withCrates('sqlite:'));
        $headers = ['idempotency-key' => str_repeat('k', $length)];

        self::assertSame($status, $site->call('POST /v1/crates', '{"label":"Books"}', $headers)->status);
    }

    private static function changeKeys(TestDatabase $base, string $change): void
    {
        $base->transaction->run(
            static fn(): int => $base->transaction->execute("UPDATE idempotency_keys {$change}"),
        );
    }

    private static function add(Site $site, string $label): OutgoingResponse
    {
        return $site->call('POST /v1/crates', "{\"label\":\"{$label}\"}", ['idempotency-key' => self::KEY]);
    }

    /** Each request has its own limits. */
    private static function stored(OutgoingResponse $response): OutgoingResponse
    {
        $limits = ['RateLimit-Policy' => '', 'RateLimit' => ''];

        return new OutgoingResponse(
            $response->status,
            $response->content,
            array_diff_key($response->headers, $limits),
            $response->errorCode,
        );
    }

    private static function assertAnswers(int $status, string $errorCode, OutgoingResponse $response): void
    {
        self::assertSame([$status, $errorCode], [$response->status, $response->errorCode]);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use DateTimeImmutable;
use DateTimeInterface;
use Orbel\Application\Caller;
use Orbel\Clock\SystemClock;
use Orbel\Http\Message\Problem;
use Orbel\Security\ApiKeys\ApiKeyPrefix;
use Orbel\Security\ApiKeys\CreateApiKey;
use Orbel\Security\ApiKeys\CreateApiKeyInput;
use Orbel\Security\CallerCheck;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Validation\Fault;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CreateApiKeyTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsTheKeyAndStoresOnlyItsHash(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $token = $site->signIn('ada');
        $logs = Reader::ofTheLogs();

        $created = $site->call('POST /v1/api-keys', '{"name":"Till"}', $token);

        $key = $site->fields($created);
        self::assertSame(['id', 'key', 'name', 'expiresAt'], array_keys($key));
        self::assertSame([201, "/v1/api-keys/{$site->field('id', $created)}"], [
            $created->status, $created->headers['Location'] ?? '',
        ]);
        $hash = hash('sha256', $site->field('key', $created));
        self::assertSame([$hash], $site->values('SELECT key_hash AS value FROM api_keys'));
        self::assertSame(['authn_token_created'], array_column($logs->lines(), 'event.name'));
    }

    public function testShowsASecretThatSigns(): void
    {
        $site = KeySite::inMemory();

        $created = $site->call('POST /v1/api-keys', '{"name":"Till","mustSign":true}', $site->signIn('ada'));

        self::assertSame(['id', 'signingSecret', 'name', 'expiresAt'], array_keys($site->fields($created)));
        self::assertStringStartsWith('acme_', $site->field('signingSecret', $created));
    }

    public function testLivesOneYearUnlessItsUserSaysWhen(): void
    {
        $site = KeySite::inMemory();
        $token = $site->signIn('ada');
        $asked = new DateTimeImmutable('+2 days')->format(DateTimeInterface::RFC3339);

        $usual = $site->call('POST /v1/api-keys', '{"name":"Till"}', $token);
        $chosen = $site->call('POST /v1/api-keys', "{\"name\":\"Till\",\"expiresAt\":\"{$asked}\"}", $token);

        $end = new DateTimeImmutable($site->field('expiresAt', $usual))->getTimestamp();
        self::assertEqualsWithDelta(new DateTimeImmutable('+1 year')->getTimestamp(), $end, 5);
        self::assertEquals(new DateTimeImmutable($asked), new DateTimeImmutable($site->field('expiresAt', $chosen)));
    }

    #[TestWith(['{"name":""}', 'name'], 'an empty name')]
    #[TestWith(['{}', 'name'], 'no name')]
    #[TestWith(['{"name":"Till","expiresAt":"2020-01-01T00:00:00Z"}', 'expiresAt'], 'a past end')]
    #[TestWith(['{"name":"Till","expiresAt":"2090-01-01T00:00:00Z"}', 'expiresAt'], 'more than a year')]
    public function testRefusesAWrongField(string $body, string $field): void
    {
        $site = KeySite::inMemory();

        $refusal = $site->call('POST /v1/api-keys', $body, $site->signIn('ada'));

        self::assertSame([422, 'invalid_input'], [$refusal->status, $refusal->errorCode]);
        self::assertStringContainsString("\"field\":\"{$field}\"", $refusal->content);
    }

    #[TestWith([100, 201], '100 characters')]
    #[TestWith([101, 422], '101 characters')]
    public function testAcceptsANameOfAHundredCharacters(int $length, int $status): void
    {
        $site = KeySite::inMemory();
        $body = '{"name":"' . str_repeat('é', $length) . '"}';

        self::assertSame($status, $site->call('POST /v1/api-keys', $body, $site->signIn('ada'))->status);
    }

    public function testAsksForARecentSignIn(): void
    {
        $site = KeySite::inMemory();
        $token = $site->signIn('ada');
        [$dayAgo, $hourAgo] = [$site->database->hoursAgo(24), $site->database->hoursAgo(1)];
        $site->database->prepare("UPDATE session_store SET since = '{$dayAgo}'");
        $site->database->prepare("UPDATE user_sessions SET created_at = '{$hourAgo}'");

        self::assertSame(
            'recent_login_required',
            $site->call('POST /v1/api-keys', '{"name":"Till"}', $token)->errorCode,
        );
    }

    public function testCreatesNoKeyForAKey(): void
    {
        $site = KeySite::inMemory();
        $key = $site->createKey($site->signIn('ada'));

        self::assertSame(
            'caller_not_accepted',
            $site->call('POST /v1/api-keys', '{"name":"Till"}', $key)->errorCode,
        );
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesMoreThanFiftyKeysThatAreNotOver(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $token = $site->signIn('ada');
        KeySite::addKeys($site->database, 49);
        $site->createKey($token);

        $refusal = $site->call('POST /v1/api-keys', '{"name":"Till"}', $token);
        self::assertSame([409, 'too_many_api_keys'], [$refusal->status, $refusal->errorCode]);

        $over = $site->database->hoursAgo(1);
        $site->database->prepare("UPDATE api_keys SET expires_at = '{$over}' WHERE id = '1'");
        self::assertSame(201, $site->call('POST /v1/api-keys', '{"name":"Till"}', $token)->status);
    }

    /** This user was suspended while the action waited for the lock. */
    public function testCreatesNothingWhenTheSessionJustEnded(): void
    {
        $this->expectException(Problem::class);
        $this->expectExceptionMessage('This session is over.');

        self::createWithoutASession(new CreateApiKeyInput());
    }

    public function testRefusesASecretThatNoRouteAccepts(): void
    {
        $input = new CreateApiKeyInput();
        $input->mustSign = true;

        $this->expectExceptionObject(
            Problem::invalid([new Fault('mustSign', Fault::UNKNOWN_FIELD, 'is not known here')]),
        );

        self::createWithoutASession($input);
    }

    private static function createWithoutASession(CreateApiKeyInput $input): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $nobody = new CallerCheck(new SystemClock(), null);
        $prefix = ApiKeyPrefix::of('acme');
        $create = new CreateApiKey($base->transaction, $nobody, $prefix, areSignedRequestsAccepted: false);
        [$input->name, $input->authorization] = ['Till', ''];
        $ada = new Caller(new SystemClock()->now(), 'ada');

        $base->transaction->run(static fn() => $create->run($ada, $input));
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Persistence\Row;
use Orbel\Security\Crypt;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SignedRequestsTest extends TestCase
{
    private const string SEND = 'POST /v1/transfers';

    private const string AMOUNT = '{"amount":12}';

    private const string USED_KEYS = 'SELECT user_id AS value FROM api_keys WHERE last_used_at IS NOT NULL';

    private const string SENT = 'SELECT id AS value FROM transfers';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testActsForTheUserOfItsKey(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $partner = SigningPartner::of($site);

        self::assertSame(201, $partner->send(self::SEND, self::AMOUNT)->status);

        self::assertStringContainsString('"amount":12', $partner->send('GET /v1/transfers?limit=1')->content);
        self::assertSame(['ada'], $site->values('SELECT user_id AS value FROM transfers'));
        self::assertSame(['ada'], $site->values(self::USED_KEYS));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesTheSameWriteTwice(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $signed = SigningPartner::of($site)->sign(self::SEND, self::AMOUNT);
        $logs = Reader::ofTheLogs();

        self::assertSame(201, $site->send(self::SEND, self::AMOUNT, $signed)->status);
        self::assertSame(401, $site->send(self::SEND, self::AMOUNT, $signed)->status);

        self::assertCount(1, $site->values(self::SENT));
        self::assertContains('The nonce was already used', array_column($logs->lines(), 'event.reason'));
    }

    public function testRefusesAWriteAgainEvenWhenItsActionRefusedIt(): void
    {
        $site = KeySite::inMemory();
        $signed = SigningPartner::of($site)->sign(self::SEND, '{"amount":0}');

        self::assertSame('empty_transfer', $site->send(self::SEND, '{"amount":0}', $signed)->errorCode);
        self::assertSame('unauthenticated', $site->send(self::SEND, '{"amount":0}', $signed)->errorCode);
    }

    public function testAnswersTheSameReadTwice(): void
    {
        $site = KeySite::inMemory();
        $signed = SigningPartner::of($site)->sign('GET /v1/transfers');
        $read = static fn(): int => $site->send('GET /v1/transfers', '', $signed)->status;

        self::assertSame([200, 200], [$read(), $read()]);
    }

    /** @param array<string, string> $changes */
    #[TestWith([['signature' => 'acme=:YQ==:']], 'another signature')]
    #[TestWith([['signature' => '']], 'an empty signature')]
    #[TestWith([['signature-input' => '']], 'no list of what is signed')]
    #[TestWith([['authorization' => 'Bearer one']], 'a session too')]
    #[TestWith([['cookie' => 'session=one']], 'a cookie too')]
    #[TestWith([['host' => 'other.example.com']], 'another address')]
    public function testNeverSaysWhyToTheCaller(array $changes): void
    {
        $site = KeySite::inMemory();
        $partner = SigningPartner::of($site);

        $refusal = $partner->send(self::SEND, self::AMOUNT, $changes);

        self::assertSame(
            self::withoutRequestId($site->call(self::SEND, self::AMOUNT)),
            self::withoutRequestId($refusal),
        );
        self::assertSame([], $site->values(self::SENT));
    }

    public function testRefusesAnOldSignature(): void
    {
        $partner = SigningPartner::of(KeySite::inMemory());

        self::assertSame(401, $partner->signingAt(time() - 310)->send('GET /v1/transfers')->status);
        self::assertSame(200, $partner->signingAt(time() - 290)->send('GET /v1/transfers')->status);
    }

    #[TestWith(['@query'])]
    #[TestWith(['content-digest'])]
    public function testRefusesWhatWasNotSigned(string $component): void
    {
        $partner = SigningPartner::of(KeySite::inMemory());

        self::assertSame(401, $partner->leavingOut($component)->send(self::SEND, self::AMOUNT)->status);
    }

    #[TestWith(['signature'])]
    #[TestWith(['signature-input'])]
    public function testNeverLooksAtTheSessionOfARequestThatIsSigned(string $header): void
    {
        $site = KeySite::inMemory();
        $session = ['authorization' => "Bearer {$site->signIn('ada')}"];

        self::assertSame(200, $site->send('GET /v1/transfers', '', $session)->status);
        self::assertSame(401, $site->send('GET /v1/transfers', '', [...$session, $header => 'one'])->status);
        self::assertSame(401, SigningPartner::of($site)->send('GET /v1/transfers', '', $session)->status);
    }

    public function testCountsANonceForEachKey(): void
    {
        $site = KeySite::inMemory();
        $nonce = 'the nonce of two partners';
        $send = static fn(SigningPartner $partner): int
            => $partner->signingWithNonce($nonce)->send(self::SEND, self::AMOUNT)->status;
        [$first, $second] = [SigningPartner::of($site), SigningPartner::of($site)];

        self::assertSame([201, 201, 401], [$send($first), $send($second), $send($second)]);
    }

    public function testKeepsANonceAsLongAsItsSignatureIsAccepted(): void
    {
        $site = KeySite::inMemory();
        $created = time();
        SigningPartner::of($site)->signingAt($created)->send(self::SEND, self::AMOUNT);

        $rows = $site->database->reads()->rows('SELECT ends_at FROM signature_nonces');

        self::assertSame([$created + 300], array_map(
            static fn(Row $row): int => $row->time('ends_at')->getTimestamp(),
            $rows,
        ));
    }

    public function testRefusesASimpleKeyAsTheOneThatSigns(): void
    {
        $site = KeySite::inMemory();
        $partner = SigningPartner::of($site);
        $site->database->prepare('UPDATE api_keys SET signing_secret = NULL');

        self::assertSame(401, $partner->send('GET /v1/transfers')->status);
    }

    public function testRefusesAnotherBodyThanTheOneOfItsDigest(): void
    {
        $site = KeySite::inMemory();
        $signed = SigningPartner::of($site)->sign(self::SEND, self::AMOUNT);
        $logs = Reader::ofTheLogs();

        self::assertSame('unauthenticated', $site->send(self::SEND, '{"amount":99}', $signed)->errorCode);

        $refusals = array_filter($logs->lines(), static fn(array $line): bool => isset($line['event.reason']));
        self::assertSame(['signature.refused'], array_column($refusals, 'event.name'));
        self::assertSame(['The body is not the one of its Content-Digest'], array_column($refusals, 'event.reason'));
    }

    #[TestWith(['DELETE FROM api_keys'], 'a key that was revoked')]
    #[TestWith(["UPDATE api_keys SET expires_at = '2026-01-01 00:00:00'"], 'a key that is over')]
    #[TestWith(["UPDATE api_keys SET signing_secret = 'unreadable'"], 'a secret that nobody can open')]
    public function testRefusesAKeyThatNoLongerSigns(string $change): void
    {
        $site = KeySite::inMemory();
        $partner = SigningPartner::of($site);
        $site->database->prepare($change);

        self::assertSame('unauthenticated', $partner->send('GET /v1/transfers')->errorCode);
    }

    public function testRefusesASimpleKeyWhereARequestIsSigned(): void
    {
        $site = KeySite::inMemory();
        $key = $site->createKey($site->signIn('ada'));

        self::assertSame('caller_not_accepted', $site->call('GET /v1/transfers', token: $key)->errorCode);
    }

    public function testSpendsNoNonceWhereASignedRequestIsNotAccepted(): void
    {
        $site = KeySite::inMemory();
        $partner = SigningPartner::of($site);

        self::assertSame('caller_not_accepted', $partner->send('POST /v1/admin-greetings', '{}')->errorCode);
        self::assertSame([], $site->values('SELECT nonce_hash AS value FROM signature_nonces'));
    }

    public function testNeverTakesASecretInAuthorization(): void
    {
        $site = KeySite::inMemory();

        self::assertSame('unauthenticated', $site->profile(SigningPartner::of($site)->secret));
    }

    public function testLooksAtNoSignatureWhereAnybodyCanCall(): void
    {
        $site = KeySite::inMemory();
        $logs = Reader::ofTheLogs();

        $answer = $site->send('POST /v1/sessions', '{"userId":"tom"}', ['signature' => 'one']);

        self::assertSame(201, $answer->status);
        self::assertNotContains('signature.refused', array_column($logs->lines(), 'event.name'));
    }

    public function testKeepsTheSecretEncrypted(): void
    {
        $site = KeySite::inMemory();
        $secret = SigningPartner::of($site)->secret;

        $kept = $site->values('SELECT signing_secret AS value FROM api_keys')[0] ?? '';

        self::assertNotSame($secret, $kept);
        self::assertSame($secret, Crypt::decrypt($kept));
    }

    private static function withoutRequestId(OutgoingResponse $answer): string
    {
        return $answer->status . preg_replace('/"requestId":"[^"]*"/', '', $answer->content);
    }
}

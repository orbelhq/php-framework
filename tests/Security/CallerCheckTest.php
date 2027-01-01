<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Clock\SystemClock;
use Orbel\Security\CallerCheck;
use Orbel\Security\TokenVerifier;
use Orbel\Testing\TestUsers;
use Orbel\Tests\Composition\Package\Directory\DirectoryTokens;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\Security\Session\SessionCounter;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CallerCheckTest extends TestCase
{
    public function testGivesTheActionItsCaller(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');

        $note = $site->call('POST /v1/notes', '{"text":"Call Tom"}', $site->signIn('ada'));

        self::assertStringContainsString('"ownerId":"ada"', $note->content);
    }

    public function testKnowsTheMachineOfSomebodyWhoIsNotSignedIn(): void
    {
        $caller = SessionCounter::on(TestDatabase::withCrates('sqlite:'))->caller();

        self::assertSame(['', '203.0.113.7'], [$caller->id, $caller->address]);
    }

    #[TestWith(['Bearer eyJh.ada==', 'ada'], 'a token of the company')]
    #[TestWith(['bearer eyJh.ada==', 'ada'], 'the first word has no case')]
    #[TestWith(['Bearer eyJh.tom==', ''], 'a wrong token')]
    #[TestWith(['Bearer eyJh.system==', ''], 'the name that the core keeps for itself')]
    #[TestWith(['Bearer eyJh.ada== eyJh.ada==', ''], 'two tokens')]
    #[TestWith(['', ''], 'no token')]
    public function testKnowsAUserWhoHasAnAccountInAnotherService(string $authorization, string $userId): void
    {
        $callers = new CallerCheck(new SystemClock(), null, new DirectoryTokens());

        self::assertSame($userId, $callers->authenticate($authorization, '')->caller->id);
    }

    #[TestWith(['Bearer eyJh.ada==', ''], 'a token of the company')]
    #[TestWith(['Bearer eyJh.tom==', 'token_expired'], 'a token that the service refuses')]
    #[TestWith(['Bearer eyJh.system==', 'invalid_token'], 'the name that the core keeps for itself')]
    #[TestWith(['', ''], 'no token')]
    public function testSaysWhyTheOtherServiceDoesNotKnowAToken(string $authorization, string $reason): void
    {
        $callers = new CallerCheck(new SystemClock(), null, new DirectoryTokens());

        self::assertSame($reason, $callers->authenticate($authorization, '')->refusal);
    }

    public function testDoesNotAskTheOtherServiceAboutAUserWhoIsAlreadyKnown(): void
    {
        $service = $this->createMock(TokenVerifier::class);
        $service->expects($this->never())->method('userIdIn');
        $users = new TestUsers();

        $known = new CallerCheck(new SystemClock(), $users, $service)->authenticate($users->signIn('ada'), '');

        self::assertSame('ada', $known->caller->id);
    }

    public function testShowsATokenAndWhereItsSessionIs(): void
    {
        $response = AccountSite::withUsers('sqlite:', 'ada')->trySignIn('ada', AccountSite::PASSWORD);

        self::assertSame([201, '/v1/sessions/current'], [$response->status, $response->headers['Location'] ?? '']);
        self::assertStringStartsWith('{"token":"', $response->content);
    }

    public function testDoesNotSayWhetherAUserExists(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');

        $known = $site->trySignIn('ada', 'another password');
        $unknown = $site->trySignIn('tom', 'another password');

        self::assertSame(401, $known->status);
        self::assertSame($known->content, $unknown->content);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsTheSessionsOfAUserWhoChangesThePassword(string $server): void
    {
        $site = AccountSite::withUsers($server, 'ada');
        $token = $site->signIn('ada');
        $body = json_encode(['currentPassword' => AccountSite::PASSWORD, 'newPassword' => 'the next one of Ada']);

        self::assertSame(204, $site->call('POST /v1/password-changes', (string) $body, $token)->status);

        self::assertSame(401, $site->status('GET /v1/sessions', $token));
        self::assertSame(401, $site->trySignIn('ada', AccountSite::PASSWORD)->status);
        self::assertSame(201, $site->trySignIn('ada', 'the next one of Ada')->status);
    }

    public function testSaysWhatOpenedASessionOfTheDatabase(): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'));

        self::assertSame([true, false], self::proofsOfTwoSessions($counter));
    }

    public function testSaysWhatOpenedASessionOfRedis(): void
    {
        $counter = SessionCounter::inRedis(TestDatabase::withCrates('sqlite:'), TestRedis::empty());

        self::assertSame([true, false], self::proofsOfTwoSessions($counter));
    }

    /** @return list<bool> whether the password opened the first one, then the second one */
    private static function proofsOfTwoSessions(SessionCounter $counter): array
    {
        return [
            $counter->isByPassword($counter->signIn('ada')->token),
            $counter->isByPassword($counter->signInWithBadge('ada')),
        ];
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAsksARecentSignIn(string $server): void
    {
        $site = AccountSite::withUsers($server, 'ada');
        $token = $site->signIn('ada');
        self::assertSame(204, $site->status('POST /v1/recent-greetings', $token));

        $transaction = $site->database->transaction;
        $old = $site->database->hoursAgo(1);
        $transaction->run(static fn() => $transaction->execute("UPDATE session_store SET since = '{$old}'"));
        $transaction->run(static fn() => $transaction->execute("UPDATE user_sessions SET created_at = '{$old}'"));

        $logs = Reader::ofTheLogs();
        $refused = $site->call('POST /v1/recent-greetings', token: $token);
        self::assertContains('authz_fail', array_column($logs->lines(), 'event.name'));
        self::assertSame([403, 'recent_login_required'], [$refused->status, $refused->errorCode]);
        self::assertSame(204, $site->status('POST /v1/recent-greetings', $site->signIn('ada')));
        self::assertSame(401, $site->status('POST /v1/recent-greetings'));
    }

    public function testSaysThatAPinIsNotEnough(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $token = $site->signIn('ada');
        $site->database->prepare("UPDATE user_sessions SET method = 'pin'");

        $refused = $site->call('POST /v1/recent-greetings', token: $token);

        self::assertSame('recent_login_required', $refused->errorCode);
        self::assertStringContainsString('A PIN is not enough to do this. Sign in another way.', $refused->content);
    }

    public function testAsksARecentSignInWithTheSessionsInRedis(): void
    {
        $redis = TestRedis::empty();
        $site = AccountSite::inRedis($redis, 'ada');
        $token = $site->signIn('ada');
        self::assertSame(204, $site->status('POST /v1/recent-greetings', $token));

        $transaction = $site->database->transaction;
        $old = $site->database->hoursAgo(1);
        $transaction->run(static fn() => $transaction->execute("UPDATE session_store SET since = '{$old}'"));
        $name = 'session:' . hash('sha256', $token);
        $stored = $redis->server->get($name);
        self::assertIsString($stored);
        $session = (array) json_decode($stored, true);
        $redis->server->set($name, (string) json_encode(array_replace($session, ['createdAt' => $old])));
        apcu_clear_cache();

        self::assertSame(403, $site->status('POST /v1/recent-greetings', $token));
    }

    public function testKeepsTheSessionsWhenTheActionRefuses(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $token = $site->signIn('ada');
        $same = json_encode(['currentPassword' => AccountSite::PASSWORD, 'newPassword' => AccountSite::PASSWORD]);

        $response = $site->call('POST /v1/password-changes', (string) $same, $token);

        self::assertSame('password_unchanged', $response->errorCode);
        self::assertSame(200, $site->status('GET /v1/sessions', $token));
    }

    public function testSignsNobodyOutWhileRedisIsFrozen(): void
    {
        $redis = TestRedis::empty();
        $site = AccountSite::inRedis($redis, 'ada');
        $token = $site->signIn('ada');
        $redis->isFrozen(1.5);

        $refused = $site->call('GET /v1/sessions', token: $token);

        self::assertSame([503, 'service_unavailable'], [$refused->status, $refused->errorCode]);
        self::assertSame('5', $refused->headers['Retry-After'] ?? null);
        self::assertSame(204, $site->status('GET /health/ready'));
        sleep(1);
        apcu_clear_cache();
        self::assertSame(200, $site->status('GET /v1/sessions', $token));
    }

    /** A key that comes back from an old copy opens nothing. */
    #[TestWith(['session:'])]
    #[TestWith(['sessions-of:'])]
    public function testEndsASessionWhenRedisLosesOneOfItsKeys(string $lost): void
    {
        $redis = TestRedis::empty();
        $counter = SessionCounter::inRedis(TestDatabase::withCrates('sqlite:'), $redis);
        $token = $counter->signIn('ada')->token;

        $redis->server->del($redis->server->keys("{$lost}*"));

        self::assertSame('', $counter->holder($token));
    }
}

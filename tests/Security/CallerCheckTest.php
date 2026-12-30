<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Tests\Cache\TestRedis;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CallerCheckTest extends TestCase
{
    public function testGivesTheActionItsCaller(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');

        $note = $site->call('POST /v1/notes', '{"text":"Call Tom"}', $site->signIn('ada'))->response;

        self::assertStringContainsString('"ownerId":"ada"', $note->content);
    }

    public function testKnowsTheMachineOfSomebodyWhoIsNotSignedIn(): void
    {
        $caller = SessionCounter::on(TestDatabase::withCrates('sqlite:'))->caller();

        self::assertSame(['', '203.0.113.7'], [$caller->id, $caller->address]);
    }

    public function testShowsATokenAndWhereItsSessionIs(): void
    {
        $response = AccountSite::withUsers('sqlite:', 'ada')->trySignIn('ada', AccountSite::PASSWORD)->response;

        self::assertSame([201, '/v1/sessions/current'], [$response->status, $response->headers['Location'] ?? '']);
        self::assertStringStartsWith('{"token":"', $response->content);
    }

    public function testDoesNotSayWhetherAUserExists(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');

        $known = $site->trySignIn('ada', 'another password');
        $unknown = $site->trySignIn('tom', 'another password');

        self::assertSame(401, $known->response->status);
        self::assertSame($known->response->content, $unknown->response->content);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsTheSessionsOfAUserWhoChangesThePassword(string $server): void
    {
        $site = AccountSite::withUsers($server, 'ada');
        $token = $site->signIn('ada');
        $body = json_encode(['currentPassword' => AccountSite::PASSWORD, 'newPassword' => 'the next one of Ada']);

        self::assertSame(204, $site->call('POST /v1/password-changes', (string) $body, $token)->response->status);

        self::assertSame(401, $site->status('GET /v1/sessions', $token));
        self::assertSame(401, $site->trySignIn('ada', AccountSite::PASSWORD)->response->status);
        self::assertSame(201, $site->trySignIn('ada', 'the next one of Ada')->response->status);
    }

    public function testKeepsTheSessionsWhenTheActionRefuses(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $token = $site->signIn('ada');
        $same = json_encode(['currentPassword' => AccountSite::PASSWORD, 'newPassword' => AccountSite::PASSWORD]);

        $outcome = $site->call('POST /v1/password-changes', (string) $same, $token);

        self::assertSame('password_unchanged', $outcome->response->errorCode);
        self::assertSame(200, $site->status('GET /v1/sessions', $token));
    }

    public function testSignsNobodyOutWhileRedisIsFrozen(): void
    {
        $redis = TestRedis::empty();
        $site = AccountSite::inRedis($redis, 'ada');
        $token = $site->signIn('ada');
        $redis->isFrozen(1.5);

        $refused = $site->call('GET /v1/sessions', token: $token)->response;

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

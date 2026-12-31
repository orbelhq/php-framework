<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Session;

use Orbel\Security\Session\SessionsUnavailable;
use Orbel\Security\SessionStart;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\Security\AccountSite;
use PHPUnit\Framework\TestCase;

final class SessionsUnavailableTest extends TestCase
{
    public function testStoresNothingWhenTheSessionsCannotBeEnded(): void
    {
        $redis = TestRedis::empty();
        $database = TestDatabase::withCrates('sqlite:');
        $counter = SessionCounter::inRedis($database, $redis);
        $changes = static function () use ($database): void {
            $database->transaction->execute('DELETE FROM session_store');
        };

        try {
            $redis->isFrozen(1.5);
            $counter->endAll('ada', $changes);
            self::fail('Redis was frozen.');
        } catch (SessionsUnavailable) {
            self::assertSame(['redis'], $counter->values('SELECT name AS value FROM session_store'));
        }
    }

    public function testKeepsTheUsersWhenRedisIsFull(): void
    {
        $redis = TestRedis::empty();
        $site = AccountSite::inRedis($redis, 'ada');
        $token = $site->signIn('ada');
        $redis->isFull();

        $status = $site->trySignIn('ada', AccountSite::PASSWORD)->status;

        self::assertSame([503, 200], [$status, $site->status('GET /v1/sessions', $token)]);
    }

    public function testSaysThatRedisIsSilentWhenItFreezesBeforeTheEnd(): void
    {
        $redis = TestRedis::empty();
        $database = TestDatabase::withCrates('sqlite:');
        $counter = SessionCounter::inRedis($database, $redis);

        $this->expectException(SessionsUnavailable::class);

        $database->transaction->run(static function () use ($database, $counter, $redis): void {
            $database->transaction->beforeCommit(static fn() => $redis->isFrozen(1.5));
            $counter->sessions->start($counter->caller(), new SessionStart('ada'));
        });
    }

    /** Such as a new password: the other devices are out, and this one stays. */
    public function testEndsNothingWhenAFullRedisRefusesTheNewSession(): void
    {
        $redis = TestRedis::empty();
        $counter = self::counter($redis);
        $token = $counter->signIn('ada')->token;
        $redis->isFull();

        try {
            $counter->endAll('ada', static function () use ($counter): void {
                $counter->sessions->start($counter->caller(), new SessionStart('ada'));
            });
            self::fail('Redis was full.');
        } catch (SessionsUnavailable) {
            self::assertSame('ada', $counter->holder($token));
        }
    }

    private static function counter(TestRedis $redis, string $server = 'sqlite:'): SessionCounter
    {
        return SessionCounter::inRedis(TestDatabase::withCrates($server), $redis);
    }
}

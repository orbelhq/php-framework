<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Security\ChosenSessionStore;
use Orbel\Security\NewSession;
use Orbel\Security\RedisSessions;
use Orbel\Security\SessionId;
use Orbel\Security\SessionStart;
use Orbel\Security\SessionsUnavailable;
use Orbel\Tests\Cache\TestRedis;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RedisSessionsTest extends TestCase
{
    private const string LIST_OF_ADA = 'sessions-of:ada';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensASessionThatEnds(string $server): void
    {
        $redis = TestRedis::empty();
        $counter = self::counter($redis, $server);
        $token = $counter->signIn('ada')->token;

        self::assertSame('ada', $counter->holder($token));
        $counter->clock->advance('2 days');
        self::assertSame('', $counter->holder($token));
    }

    public function testStoresOnlyTheHashOfATokenAndItsEnd(): void
    {
        $redis = TestRedis::empty();
        $token = self::counter($redis)->signIn('ada')->token;

        self::assertEqualsCanonicalizing(
            ['session:' . hash('sha256', $token) => 172_800, self::LIST_OF_ADA => 172_800],
            $redis->lives(),
        );
    }

    /** SESSION_DAYS became smaller. */
    public function testKeepsTheListAsLongAsItsLongestSession(): void
    {
        $redis = TestRedis::empty();
        $counter = self::counter($redis);
        $counter->signIn('ada');
        $redis->server->expire(self::LIST_OF_ADA, 1_000_000);

        $counter->signIn('ada');

        self::assertGreaterThan(900_000, $redis->server->ttl(self::LIST_OF_ADA));
    }

    public function testEndsTheOldestSessionBeyondTheLimit(): void
    {
        $redis = TestRedis::empty();
        $counter = self::counter($redis);
        $other = $counter->signIn('tom')->token;
        $tokens = [];

        foreach (range(1, 4) as $number) {
            usleep(2_000);
            $tokens[$number] = $counter->signIn('ada')->token;
        }

        self::assertSame(['', 'ada', 'ada', 'ada', 'tom'], array_map($counter->holder(...), [...$tokens, $other]));
        self::assertCount(3 + 1 + 2, $redis->lives());
    }

    public function testKeepsTheNewSessionWhateverTheTimeOfTheOthers(): void
    {
        $redis = TestRedis::empty();

        foreach (range(1, 3) as $number) {
            $redis->server->zAdd(self::LIST_OF_ADA, 9_999_999_999_999, "other{$number}");
        }

        $counter = self::counter($redis);

        self::assertSame('ada', $counter->holder($counter->signIn('ada')->token));
        self::assertSame(3, $redis->server->zCard(self::LIST_OF_ADA));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsAllTheSessionsOfAUser(string $server): void
    {
        $redis = TestRedis::empty();
        $counter = self::counter($redis, $server);
        $tokens = [$counter->signIn('ada')->token, $counter->signIn('ada')->token, $counter->signIn('tom')->token];

        $counter->endAll('ada');

        self::assertSame(['', '', 'tom'], array_map($counter->holder(...), $tokens));
        self::assertCount(2, $redis->lives());
        $counter->clock->advance('1 second');
        self::assertSame('ada', $counter->holder($counter->signIn('ada')->token));
    }

    public function testEndsNothingWhenTheActionFails(): void
    {
        $redis = TestRedis::empty();
        $counter = self::counter($redis);
        $token = $counter->signIn('ada')->token;

        try {
            $counter->endAll('ada', static fn() => throw new RuntimeException('The action fails.'));
        } catch (RuntimeException) {
            self::assertSame('ada', $counter->holder($token));
        }
    }

    /** The first try had already added its session. */
    public function testOpensOneSessionWhenTheDatabaseCancelsTheFirstTry(): void
    {
        $redis = TestRedis::empty();
        $database = TestDatabase::withCrates('sqlite:');
        $counter = SessionCounter::inRedis($database, $redis);
        $old = $counter->signIn('ada')->token;
        $cancelled = new DatabaseError(Failure::Deadlock, new SqlError('40001', 'Cancelled.'), 'COMMIT');
        $answers = [static fn() => throw $cancelled, static fn() => null];

        $database->transaction->run(static function () use ($database, $counter, &$answers): void {
            $counter->sessions->start($counter->caller(), new SessionStart('ada'));
            $database->transaction->beforeCommit(array_shift($answers) ?? self::fail('It began three times.'));
        });

        self::assertSame('ada', $counter->holder($old));
        self::assertSame(2, $redis->server->zCard(self::LIST_OF_ADA));
        self::assertCount(3, $redis->lives());
    }

    public function testOpensNoSessionWhenTheActionFails(): void
    {
        $redis = TestRedis::empty();
        $database = TestDatabase::withCrates('sqlite:');
        $counter = SessionCounter::inRedis($database, $redis);

        try {
            $database->transaction->run(static function () use ($counter): never {
                $counter->sessions->start($counter->caller(), new SessionStart('ada'));

                throw new RuntimeException('The action fails.');
            });
        } catch (RuntimeException) {
            self::assertSame([], $redis->lives());
        }
    }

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

        $status = $site->trySignIn('ada', AccountSite::PASSWORD)->response->status;

        self::assertSame([503, 200], [$status, $site->status('GET /v1/sessions', $token)]);
    }

    /** Another server opens three sessions between the end of this one and its cleaning. */
    public function testKeepsTheLastSessionsWhenSeveralOpenTogether(): void
    {
        $redis = TestRedis::empty();
        $database = TestDatabase::withCrates('sqlite:');
        $counter = SessionCounter::inRedis($database, $redis);
        $others = [];

        $first = $database->transaction->run(static function () use ($database, $counter, &$others): NewSession {
            $database->transaction->afterCommit(static function () use ($counter, &$others): void {
                $others = array_map(static fn(): string => $counter->signIn('ada')->token, range(1, 3));
            });

            return $counter->sessions->start($counter->caller(), new SessionStart('ada'));
        });

        self::assertSame(['', 'ada', 'ada', 'ada'], array_map($counter->holder(...), [$first->token, ...$others]));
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

    /** Another device ended them all a moment ago. */
    public function testFindsNoSessionToEndInAnEmptyList(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $chosen = new ChosenSessionStore($database->transaction, $database->readSide, 'redis');
        $sessions = new RedisSessions(TestRedis::empty()->client(), $database->transaction, $chosen, 3);

        self::assertFalse($sessions->removeOne('ada', SessionId::new()));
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

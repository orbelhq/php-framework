<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Session;

use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Security\NewSession;
use Orbel\Security\Session\ChosenSessionStore;
use Orbel\Security\Session\RedisSessions;
use Orbel\Security\Session\SessionId;
use Orbel\Security\SessionStart;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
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

            return $counter->start($counter->caller(), new SessionStart('ada'));
        });

        self::assertSame(['', 'ada', 'ada', 'ada'], array_map($counter->holder(...), [$first->token, ...$others]));
    }

    /** Another device ended them all a moment ago. */
    public function testFindsNoSessionToEndInAnEmptyList(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $chosen = new ChosenSessionStore($database->transaction, $database->readSide, 'redis');
        $sessions = new RedisSessions(TestRedis::empty()->client(), $database->transaction, $chosen, 3, null);

        self::assertFalse($sessions->removeOne('ada', SessionId::new()));
    }

    private static function counter(TestRedis $redis, string $server = 'sqlite:'): SessionCounter
    {
        return SessionCounter::inRedis(TestDatabase::withCrates($server), $redis);
    }
}

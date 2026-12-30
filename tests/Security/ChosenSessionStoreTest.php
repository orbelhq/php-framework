<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use LogicException;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Security\ChosenSessionStore;
use Orbel\Tests\Cache\TestRedis;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ChosenSessionStoreTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    /** It started while its database was silent, so nothing had been checked. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensNoSessionInAStoreThatNobodyNoted(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->moveTo('redis');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel migrate');

        $counter->signIn('ada');
    }

    public function testStaysReadyWhenADeploymentMovesTheSessions(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('accounts', $base);
        self::assertSame(204, $site->call('GET /health/ready')->response->status);

        self::store($base, 'redis')->note();

        self::assertSame(204, $site->call('GET /health/ready')->response->status);
    }

    /** It started while its database was silent, so nothing had been checked. */
    public function testIsNeverReadyWithAStoreThatNobodyNoted(): void
    {
        $logs = Reader::ofTheLogs();
        $base = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('accounts', $base);
        self::store($base, 'redis')->note();

        $statuses = array_map(
            static fn(): int => $site->call('GET /health/ready')->response->status,
            range(1, 2),
        );

        self::assertSame([503, 503], $statuses);
        self::assertStringContainsString('Run: orbel migrate', $logs->text());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheSessionsThatDoNotMove(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $token = $counter->signIn('ada')->token;

        $counter->moveTo('database');

        self::assertSame('ada', $counter->holder($token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsTheSessionsOfAServerAheadOfTheDatabase(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->clock->advance('10 years');
        $token = $counter->signIn('ada')->token;

        $counter->moveTo('redis');
        $counter->moveTo('database');

        self::assertSame('', $counter->holder($token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheNewSessionsOfAServerBehindTheDatabase(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->moveTo('redis');
        $counter->moveTo('database');

        self::assertSame('ada', $counter->holder($counter->signIn('ada')->token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAStoreThatNobodyNoted(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        self::store($database, 'database')->note();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('SESSION_STORE is "redis", and the sessions were not kept there until now. Run');

        self::store($database, 'redis')->refuseChange();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChecksTheStoreWhileAnotherOneWrites(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        self::store($database, 'database')->note();
        $other = self::store($database->again(), 'database');

        $this->expectNotToPerformAssertions();

        $database->transaction->run(static function () use ($database, $other): void {
            $database->transaction->lock('session_store');
            $other->refuseChange();
        });
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWaitsForAnotherOneThatNotes(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        $other = self::store($database->again(), 'redis');

        $failure = $database->transaction->run(static function () use ($database, $other): ?Failure {
            $database->transaction->lock('session_store');

            try {
                $other->note();
            } catch (DatabaseError $error) {
                return $error->failure;
            }

            return null;
        });

        self::assertSame(Failure::LockTimeout, $failure);
    }

    /** It did not start again. */
    public function testTellsAServerThatRunsThatTheSessionsCameBack(): void
    {
        $redis = TestRedis::empty();
        $database = TestDatabase::withCrates('sqlite:');
        $counter = SessionCounter::inRedis($database, $redis);
        $token = $counter->signIn('ada')->token;
        self::assertSame('ada', $counter->holder($token));

        foreach (['database', 'redis'] as $store) {
            usleep(2_000);
            self::store($database, $store)->note();
        }

        sleep(3);
        self::assertSame('', $counter->holder($token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsTheSessionsThatMovedAwayThenCameBackToRedis(string $server): void
    {
        $redis = TestRedis::empty();
        $counter = SessionCounter::inRedis(TestDatabase::withCrates($server), $redis);
        $token = $counter->signIn('ada')->token;

        $counter->moveTo('database');
        $counter->moveTo('redis');

        self::assertSame('', $counter->holder($token));
        self::assertSame('ada', $counter->holder($counter->signIn('ada')->token));
    }

    private static function store(TestDatabase $database, string $name): ChosenSessionStore
    {
        return new ChosenSessionStore($database->transaction, $database->readSide, $name);
    }
}

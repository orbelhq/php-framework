<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use LogicException;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Security\ChosenSessionStore;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ChosenSessionStoreTest extends TestCase
{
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

    private static function store(TestDatabase $database, string $name): ChosenSessionStore
    {
        return new ChosenSessionStore($database->transaction, $database->readSide, $name);
    }
}

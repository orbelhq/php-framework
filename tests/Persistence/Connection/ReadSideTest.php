<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Connection;

use InvalidArgumentException;
use LogicException;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Connection\ReplicaUnavailable;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ReadSideTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSeesWhatOthersStoredAMomentAgo(string $server): void
    {
        $base = self::withNames($server);

        self::assertSame([1, 2], self::countsAroundAnAddition($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSeesOneMomentWhenItIsAsked(string $server): void
    {
        $base = self::withNames($server);

        $counts = $base->readSide->repeatableRead(static fn(): array => self::countsAroundAnAddition($base));
        self::assertSame([1, 1], $counts);
        self::assertSame(2, self::total($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCannotWrite(string $server): void
    {
        $base = self::withNames($server);
        $this->expectException(DatabaseError::class);

        $base->connection->read(Statement::of("INSERT INTO names (name) VALUES ('Eve')", []));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesToOpenTheConnectionToChanges(string $server): void
    {
        $base = self::withNames($server);
        $this->expectException(LogicException::class);

        $base->reads()->rows('SET SESSION TRANSACTION READ WRITE');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesToWriteInTheMiddleOfAnAction(string $server): void
    {
        $base = self::withNames($server);
        $this->expectExceptionMessage('A read changes nothing: "DELETE FROM names"');
        $this->expectException(LogicException::class);

        $base->transaction->run(static fn(): array => $base->reads()->rows('DELETE FROM names'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSeesWhatTheActionStoredSoFar(string $server): void
    {
        $base = self::withNames($server);

        self::assertSame(2, $base->transaction->run(static function () use ($base): int {
            self::add($base, 'Bob');

            return self::total($base);
        }));
    }

    public function testRefusesACopyOfAnotherType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DATABASE_REPLICA_URL is postgresql and DATABASE_URL is sqlite.');

        TestDatabase::empty('sqlite:')->withCopy(TestDatabase::unreachable());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsTheCopyOnlyWhenItIsAsked(string $server): void
    {
        $copy = self::withNames($server);
        $copy->transaction->run(static fn() => self::add($copy, 'Bob'));
        $base = self::withNames($server)->withCopy($copy);

        self::assertSame(2, $base->readSide->fromReplica(static fn(): int => self::total($base)));
        self::assertSame(1, self::total($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNeverReadsTheMainDatabaseInPlaceOfACopyThatDoesNotAnswer(string $server): void
    {
        $base = self::withNames($server)->withCopy(TestDatabase::refused($server));

        try {
            $base->readSide->fromReplica(static fn(): int => self::total($base));
            self::fail('The main database answered.');
        } catch (ReplicaUnavailable) {
            self::assertSame(1, self::total($base));
        }
    }

    public function testAsksNothingOfTheMainDatabaseWhenThereIsNoCopy(): void
    {
        $engine = $this->createMock(Engine::class);
        $engine->expects(self::never())->method('unsupportedReason');
        $main = new Connection($engine, Metrics::ofTheProgram());

        $reads = new ReadSide($main, $main, new Transaction($main));

        self::assertSame('read', $reads->fromReplica(static fn(): string => 'read'));
    }

    /** @param literal-string $sql */
    #[TestWith(['INSERT INTO names (name) SELECT name FROM names'], 'an addition')]
    #[TestWith(['WITH gone AS (DELETE FROM names) SELECT 1'], 'a deletion inside of a read')]
    #[TestWith(['SELECT name INTO copies FROM names'], 'a new table')]
    #[TestWith(['VACUUM'], 'a work on the files')]
    public function testRefusesWhatIsNotOnlyARead(string $sql): void
    {
        $base = self::withNames('sqlite:');
        $this->expectException(LogicException::class);

        $base->transaction->run(static fn(): array => $base->reads()->rows($sql));
    }

    /** @param literal-string $sql */
    #[TestWith(["-- DELETE nothing\nSELECT name FROM names WHERE name <> 'DROP'"], 'a text or a comment')]
    #[TestWith(['/* the last update */ SELECT name AS "update" FROM names'], 'a name or a long comment')]
    #[TestWith(['WITH some AS (SELECT name FROM names) SELECT name FROM some'], 'no such word')]
    public function testReadsAWordThatChangesNothing(string $sql): void
    {
        $base = self::withNames('sqlite:');

        self::assertCount(1, $base->transaction->run(static fn(): array => $base->reads()->rows($sql)));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCannotWriteInOneMoment(string $server): void
    {
        $base = self::withNames($server);
        $this->expectException(DatabaseError::class);

        $base->transaction->run(static fn() => self::add($base, 'Eve'), Isolation::RepeatableRead);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsAgainAfterItStoppedWaiting(string $server): void
    {
        $base = self::withNames($server);
        self::total($base);

        $base->readSide->stopWaiting();

        self::assertSame(1, self::total($base));
    }

    /** @return array{int, int} */
    private static function countsAroundAnAddition(TestDatabase $base): array
    {
        $before = self::total($base);
        $other = $base->again();
        $other->transaction->run(static fn() => self::add($other, 'Bob'));

        return [$before, self::total($base)];
    }

    private static function total(TestDatabase $base): int
    {
        return count($base->reads()->rows('SELECT name FROM names'));
    }

    private static function add(TestDatabase $base, string $name): void
    {
        $base->transaction->execute('INSERT INTO names (name) VALUES (?)', $name);
    }

    private static function withNames(string $server): TestDatabase
    {
        $base = TestDatabase::empty($server);
        $base->prepare('CREATE TABLE names (name VARCHAR(40) PRIMARY KEY)');
        $base->transaction->run(static fn() => self::add($base, 'Ada'));

        return $base;
    }
}

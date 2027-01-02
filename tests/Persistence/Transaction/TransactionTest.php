<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Transaction;

use LogicException;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\Result;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Row;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class TransactionTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNamesTheTablesThatAreThere(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $base->prepare('DROP TABLE box_seals');

        $names = $base->transaction->run($base->transaction->tableNames(...));

        self::assertContains('crates', $names);
        self::assertNotContains('box_seals', $names);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresAllOrNothing(string $server): void
    {
        $base = self::withNames($server);

        $failure = self::failureOf(static fn() => $base->transaction->run(static function () use ($base): void {
            self::add($base, 'Ada');

            throw new RuntimeException('The action fails.');
        }));

        self::assertInstanceOf(RuntimeException::class, $failure);
        self::assertSame([], self::names($base));
        $base->transaction->run(static fn() => self::add($base, 'Ada'));
        self::assertSame(['Ada'], self::names($base));
    }

    /** MySQL would store the first line. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresNothingWhenTheCodeHidesAnError(string $server): void
    {
        $base = self::withNames($server);

        $failure = self::failureOf(static fn() => $base->transaction->run(static function () use ($base): void {
            self::add($base, 'Ada');
            self::failureOf(static fn() => self::add($base, 'Ada'));
        }));

        self::assertInstanceOf(DatabaseError::class, $failure);
        self::assertSame(Failure::Duplicate, $failure->failure);
        self::assertSame([], self::names($base));
    }

    /** A deadlock is such an error, and then MySQL has left the transaction: it would keep the next line alone. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSendsNothingMoreAfterAnError(string $server): void
    {
        $base = self::withNames($server);
        [$first, $second] = [null, null];

        $work = static function () use ($base, &$first, &$second): void {
            self::add($base, 'Ada');
            $first = self::failureOf(static fn() => self::add($base, 'Ada'));
            $second = self::failureOf(static fn() => self::add($base, 'Grace'));
        };

        self::failureOf(static fn() => $base->transaction->run($work));

        self::assertInstanceOf(DatabaseError::class, $first);
        self::assertSame($first, $second);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSaysWhetherALineIsNew(string $server): void
    {
        $base = self::withNames($server);
        $add = static fn(): bool => $base->transaction->insertOrIgnore('INSERT INTO names (name) VALUES (?)', 'Ada');

        self::assertTrue($base->transaction->run($add));
        self::assertFalse($base->transaction->run($add));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStartsAgainWhenTheDatabaseCancelsIt(string $server): void
    {
        $base = self::withNames($server);
        $tries = 0;
        $base->transaction->run(static function () use ($base, &$tries): void {
            self::add($base, 'Ada');
            ++$tries;

            if ($tries < 3) {
                throw new DatabaseError(Failure::Deadlock, new SqlError('HY000', 'deadlock'), 'COMMIT');
            }
        });

        self::assertSame([3, ['Ada']], [$tries, self::names($base)]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesToWriteOutsideOfAnAction(string $server): void
    {
        $base = self::withNames($server);
        $this->expectException(LogicException::class);

        self::add($base, 'Ada');
    }

    public function testRefusesToSaveNothingOfAVersionThatTheCallerNames(): void
    {
        $base = self::withNames('sqlite:');
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('This action corrects or removes a thing, and saved nothing.');

        $base->transaction->run(static fn(): int => 0, expected: 1);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWaitsForALineThatAnotherOneKeeps(string $server): void
    {
        $base = self::withNames($server);
        $base->transaction->run(static fn() => self::add($base, 'Ada'));
        $other = $base->again();

        $sql = 'SELECT name FROM names WHERE name = ?';
        $ask = static fn(TestDatabase $one): array => $one->transaction->rowsForUpdate($sql, 'Ada');

        self::assertBusy($base, $other, $ask);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWaitsForANameThatAnotherOneLocks(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::assertBusy($base, $base->again(), static fn(TestDatabase $one) => $one->database->lock('the only van'));
    }

    public function testGivesUpAfterThreeTries(): void
    {
        $tries = 0;
        $work = static function () use (&$tries): never {
            ++$tries;

            throw new DatabaseError(Failure::Deadlock, new SqlError('HY000', 'deadlock'), 'COMMIT');
        };

        self::failureOf(static fn() => self::withNames('sqlite:')->transaction->run($work));

        self::assertSame(3, $tries);
    }

    public function testSaysThatTheEndIsUnknownWhenTheConnectionIsLost(): void
    {
        $server = self::createStub(OpenConnection::class);
        $server->method('query')->willReturn(new Result([], 1));
        $server->method('run')->willThrowException(new SqlError('08006', 'closed'));
        $engine = self::createConfiguredStub(Engine::class, ['open' => $server, 'failure' => Failure::ConnectionLost]);
        $transaction = new Transaction(new Connection($engine, Metrics::ofTheProgram()));

        $failure = self::failureOf(static fn() => $transaction->run(
            static fn(): int => $transaction->execute('DELETE FROM names'),
        ));

        self::assertSame(Failure::CommitUnknown, $failure instanceof DatabaseError ? $failure->failure : null);
    }

    /** @param callable(TestDatabase): mixed $lock */
    private static function assertBusy(TestDatabase $base, TestDatabase $other, callable $lock): void
    {
        $failure = $base->transaction->run(static function () use ($base, $other, $lock): ?Throwable {
            $lock($base);

            return self::failureOf(static fn(): mixed => $other->transaction->run(static fn(): mixed => $lock($other)));
        });

        self::assertInstanceOf(DatabaseError::class, $failure);
        self::assertSame(Failure::LockTimeout, $failure->failure);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testForgetsEverythingWhenItIsAbandoned(string $server): void
    {
        $base = self::withNames($server);
        $heard = [];
        $interrupted = static function () use ($base, &$heard): never {
            self::add($base, 'Ada');
            $base->transaction->onRollback(static function () use (&$heard): void {
                $heard[] = 'undone';
            });
            $base->transaction->afterCommit(static function () use (&$heard): void {
                $heard[] = 'stored';
            });
            $base->transaction->abandon();

            throw new RuntimeException('The program was interrupted.');
        };

        self::failureOf(static fn(): mixed => $base->transaction->run($interrupted));

        self::assertFalse($base->transaction->isOpen);
        self::assertSame([['undone'], []], [$heard, self::names($base)]);
    }

    private static function withNames(string $server): TestDatabase
    {
        $base = TestDatabase::empty($server);
        $base->prepare('CREATE TABLE names (name VARCHAR(40) PRIMARY KEY)');

        return $base;
    }

    private static function add(TestDatabase $base, string $name): void
    {
        $base->transaction->execute('INSERT INTO names (name) VALUES (?)', $name);
    }

    /** @param callable(): mixed $work */
    private static function failureOf(callable $work): ?Throwable
    {
        try {
            $work();
        } catch (Throwable $failure) {
            return $failure;
        }

        return null;
    }

    /** @return list<string> */
    private static function names(TestDatabase $base): array
    {
        $rows = $base->reads()->rows('SELECT name FROM names');

        return array_map(static fn(Row $row): string => $row->text('name'), $rows);
    }
}

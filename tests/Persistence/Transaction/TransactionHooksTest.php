<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Transaction;

use LogicException;
use Orbel\Observability\Log;
use Orbel\Persistence\Row;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class TransactionHooksTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesTheWorkThatFollowsInAnotherTransaction(string $server): void
    {
        $base = self::withNames($server);

        $base->transaction->run(static function () use ($base): void {
            $base->transaction->afterCommit(
                static fn() => $base->transaction->run(static fn() => self::add($base, 'Tom')),
            );
            self::add($base, 'Ada');
        });

        self::assertSame(['Ada', 'Tom'], self::names($base));
    }

    public function testStoresNothingWhenTheWorkBeforeTheCommitFails(): void
    {
        $base = self::withNames('sqlite:');

        self::failureOf(static fn() => $base->transaction->run(static function () use ($base): void {
            $base->transaction->beforeCommit(static fn() => throw new RuntimeException('It cannot be done.'));
            self::add($base, 'Ada');
        }));

        self::assertSame([], self::names($base));
    }

    public function testDoesNotDoTheWorkBeforeTheCommitOfAnActionThatFailed(): void
    {
        $base = self::withNames('sqlite:');
        $done = 0;

        $action = static function () use ($base, &$done): never {
            $base->transaction->beforeCommit(static function () use (&$done): void {
                ++$done;
            });

            throw new RuntimeException('The action fails.');
        };
        self::failureOf(static fn() => $base->transaction->run($action));
        $base->transaction->run(static fn() => self::add($base, 'Ada'));

        self::assertSame(0, $done);
    }

    public function testUndoesTheLastWorkFirst(): void
    {
        $base = self::withNames('sqlite:');
        $undone = '';

        $action = static function () use ($base, &$undone): never {
            $base->transaction->onRollback(static function () use (&$undone): void {
                $undone .= 'first';
            });
            $base->transaction->onRollback(static function () use (&$undone): void {
                $undone .= 'second ';
            });

            throw new RuntimeException('The action fails.');
        };
        self::failureOf(static fn() => $base->transaction->run($action));

        self::assertSame('second first', $undone);
    }

    public function testRefusesWorkThatPrecedesNothing(): void
    {
        $this->expectException(LogicException::class);

        self::withNames('sqlite:')->transaction->beforeCommit(static function (): void {});
    }

    public function testDoesNotDoTheWorkThatFollowsAnActionThatFailed(): void
    {
        $base = self::withNames('sqlite:');
        $followed = 0;

        $action = static function () use ($base, &$followed): never {
            $base->transaction->afterCommit(static function () use (&$followed): void {
                ++$followed;
            });

            throw new RuntimeException('The action fails.');
        };
        self::failureOf(static fn() => $base->transaction->run($action));
        $base->transaction->run(static fn() => self::add($base, 'Ada'));

        self::assertSame(0, $followed);
    }

    public function testKeepsWhatIsStoredWhenTheWorkThatFollowsFails(): void
    {
        $base = self::withNames('sqlite:');
        $logs = Reader::ofTheLogs();

        $result = $base->transaction->run(static function () use ($base): string {
            $base->transaction->afterCommit(static fn() => throw new RuntimeException('The first one fails.'));
            $base->transaction->afterCommit(static fn() => Log::info('test.followed', 'The second one ran'));

            return 'stored';
        });

        self::assertSame('stored', $result);
        self::assertSame(['exception', 'test.followed'], array_column($logs->lines(), 'event.name'));
    }

    public function testRefusesWorkThatFollowsNothing(): void
    {
        $this->expectException(LogicException::class);

        self::withNames('sqlite:')->transaction->afterCommit(static function (): void {});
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

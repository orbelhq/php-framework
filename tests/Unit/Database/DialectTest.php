<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Dialect;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DialectTest extends TestCase
{
    #[TestWith([Dialect::Sqlite, '`order`'])]
    #[TestWith([Dialect::Postgres, '"order"'])]
    #[TestWith([Dialect::Mysql, '`order`'])]
    public function testANameIsQuoted(Dialect $dialect, string $quoted): void
    {
        self::assertSame($quoted, $dialect->quote('order'));
    }

    #[TestWith([Dialect::Sqlite, 'INTEGER PRIMARY KEY AUTOINCREMENT', 'TEXT'])]
    #[TestWith([Dialect::Postgres, 'BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY', 'TIMESTAMPTZ'])]
    #[TestWith([Dialect::Mysql, 'BIGINT AUTO_INCREMENT PRIMARY KEY', 'DATETIME(3)'])]
    public function testEachDatabaseHasItsTypes(Dialect $dialect, string $id, string $time): void
    {
        self::assertSame([$id, $time], [$dialect->idType(), $dialect->timeType()]);
    }

    #[TestWith([Dialect::Sqlite, 'ON CONFLICT (id) DO NOTHING', 'ON CONFLICT (id) DO UPDATE SET a = ?, b = ?'])]
    #[TestWith([Dialect::Postgres, 'ON CONFLICT (id) DO NOTHING', 'ON CONFLICT (id) DO UPDATE SET a = ?, b = ?'])]
    #[TestWith([Dialect::Mysql, 'ON DUPLICATE KEY UPDATE id = id', 'ON DUPLICATE KEY UPDATE a = ?, b = ?'])]
    public function testARowThatIsThereStaysOrChanges(Dialect $dialect, string $stays, string $changes): void
    {
        self::assertSame([$stays, $changes], [$dialect->upsert(), $dialect->upsert('a', 'b')]);
        self::assertSame($changes, $dialect->upsertAs(['a' => '?', 'b' => '?']));
    }

    #[TestWith([Dialect::Sqlite, 'HY000', 5])]
    #[TestWith([Dialect::Postgres, '40P01', 7])]
    #[TestWith([Dialect::Mysql, '40001', 1213])]
    #[TestWith([Dialect::Mysql, 'HY000', 1205])]
    public function testAStatementThatDidNothingCanBeSentAgain(Dialect $dialect, string $state, int $code): void
    {
        $error = self::error($state, $code);

        self::assertSame([true, false], [$dialect->isBusy($error), $dialect->isLost($error)]);
    }

    #[TestWith([Dialect::Postgres, '25006', 7])]
    #[TestWith([Dialect::Mysql, '25006', 1792])]
    #[TestWith([Dialect::Mysql, 'HY000', 1836])]
    public function testAServerThatTakesNoWriteSaysSo(Dialect $dialect, string $state, int $code): void
    {
        $error = self::error($state, $code);

        self::assertSame([true, true], [$dialect->isReadOnly($error), $dialect->isBusy($error)]);
        self::assertFalse(Dialect::Sqlite->isReadOnly($error) || $dialect->isLost($error));
    }

    #[TestWith(['--read-only', true])]
    #[TestWith(['--super-read-only', true])]
    #[TestWith(['--secure-file-priv', false])]
    public function testMysqlNamesTheOptionThatRefusesTheStatement(string $option, bool $isReadOnly): void
    {
        $message = "The MySQL server is running with the $option option so it cannot execute this statement";

        self::assertSame($isReadOnly, Dialect::Mysql->isReadOnly(self::error('HY000', 1290, $message)));
    }

    public function testEachServerIsAskedWhetherItTakesWrites(): void
    {
        $postgres = "SELECT CASE current_setting('transaction_read_only') WHEN 'off' THEN 1 ELSE 0 END";
        $mysql = 'SELECT NOT (@@global.read_only OR @@global.innodb_read_only)';
        $queries = array_map(static fn(Dialect $dialect): string => $dialect->writableQuery(), Dialect::cases());

        self::assertSame(['SELECT 1', $postgres, $mysql], $queries);
    }

    #[TestWith([Dialect::Postgres, '42703', 7])]
    #[TestWith([Dialect::Mysql, '42S22', 1054])]
    public function testAColumnThatIsNotThereIsNamedByItsState(Dialect $dialect, string $state, int $code): void
    {
        self::assertTrue($dialect->isUnknownColumn(self::error($state, $code)));
        self::assertFalse($dialect->isUnknownColumn(self::error('42P01', $code + 1)));
    }

    #[TestWith([Dialect::Postgres, 'HY000', 7])]
    #[TestWith([Dialect::Postgres, '57P01', 7])]
    #[TestWith([Dialect::Mysql, 'HY000', 2006])]
    public function testALostConnectionIsNotABusyDatabase(Dialect $dialect, string $state, int $code): void
    {
        $error = self::error($state, $code);

        self::assertSame([false, true], [$dialect->isBusy($error), $dialect->isLost($error)]);
        self::assertFalse(Dialect::Sqlite->isLost($error));
    }

    /**
     * @param array{0: string, 1: int, 2?: string} $refusal
     */
    #[TestWith([Dialect::Sqlite, ['23000', 19, 'UNIQUE constraint failed: tags.name']])]
    #[TestWith([Dialect::Postgres, ['23505', 7]])]
    #[TestWith([Dialect::Mysql, ['23000', 1062]])]
    public function testEachDatabaseNamesATakenValue(Dialect $dialect, array $refusal): void
    {
        $error = self::error(...$refusal);

        self::assertSame([true, false], [$dialect->isTaken($error), $dialect->isLinked($error)]);
    }

    /**
     * @param array{0: string, 1: int, 2?: string} $refusal
     */
    #[TestWith([Dialect::Sqlite, ['23000', 19, 'FOREIGN KEY constraint failed']])]
    #[TestWith([Dialect::Postgres, ['23503', 7]])]
    #[TestWith([Dialect::Mysql, ['23000', 1451]])]
    #[TestWith([Dialect::Mysql, ['23000', 1452]])]
    public function testEachDatabaseNamesARowThatDependsOnAnother(Dialect $dialect, array $refusal): void
    {
        $error = self::error(...$refusal);

        self::assertSame([false, true], [$dialect->isTaken($error), $dialect->isLinked($error)]);
    }

    public function testAnErrorWithoutAStateIsNoneOfThem(): void
    {
        $error = new PDOException('could not find driver');

        foreach (Dialect::cases() as $dialect) {
            self::assertFalse($dialect->isBusy($error) || $dialect->isLost($error));
            self::assertFalse($dialect->isTaken($error) || $dialect->isLinked($error));
        }
    }

    private static function error(string $state, int $code, string $message = ''): PDOException
    {
        $error = new PDOException($message);
        $error->errorInfo = [$state, $code, $message];

        return $error;
    }

    #[TestWith([Dialect::Sqlite, null])]
    #[TestWith([Dialect::Postgres, 'SET statement_timeout = 2000'])]
    #[TestWith([Dialect::Mysql, 'SET SESSION innodb_lock_wait_timeout = 2 /*!50708 , max_execution_time = 2000 */'])]
    public function testAStatementHasALimitOfTime(Dialect $dialect, ?string $sql): void
    {
        self::assertSame($sql, $dialect->limit(2));
    }
}

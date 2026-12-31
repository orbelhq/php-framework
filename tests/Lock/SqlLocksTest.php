<?php

declare(strict_types=1);

namespace Orbel\Tests\Lock;

use Orbel\Lock\SqlLocks;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class SqlLocksTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesALockThatEnded(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $locks = new SqlLocks($base->transaction);
        $locks->take('import', 'first', 60);
        self::end($base);

        $locks->take('import', 'second', 60);

        self::assertSame(['second'], self::owners($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheLockOfTheNextOwner(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $locks = new SqlLocks($base->transaction);
        $locks->take('import', 'first', 60);
        self::end($base);
        $locks->take('import', 'second', 60);

        $locks->release('import', 'first');

        self::assertSame(['second'], self::owners($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesOldLocksAway(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $locks = new SqlLocks($base->transaction);
        $locks->take('import', 'killed', 60);
        self::end($base);
        $locks->take('export', 'first', 60);

        SqlLocks::oldRows()->removeBatch($base->transaction);

        self::assertSame(['first'], self::owners($base));
    }

    private static function end(TestDatabase $base): void
    {
        $base->prepare("UPDATE locks SET ends_at = '2026-01-01 00:00:00'");
    }

    /** @return list<string> */
    private static function owners(TestDatabase $base): array
    {
        $rows = $base->readSide->rows(Statement::of('SELECT owner FROM locks', []));

        return array_map(static fn(Row $row): string => $row->text('owner'), $rows);
    }
}

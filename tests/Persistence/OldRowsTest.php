<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Orbel\Persistence\OldRows;
use Orbel\Persistence\Row;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class OldRowsTest extends TestCase
{
    private const string ADD = 'INSERT INTO locks (name, owner, ends_at) ';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsALineForAWhileAfterItsEnd(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::add($base, 'two days ago', '-2 days');
        self::add($base, 'yesterday', '-23 hours');
        self::add($base, 'tomorrow', '+1 day');

        new OldRows('locks', 'name', 'ends_at', '1 day')->removeBatch($base->transaction);

        $left = $base->reads()->rows('SELECT name FROM locks ORDER BY ends_at');
        self::assertSame(
            ['yesterday', 'tomorrow'],
            array_map(static fn(Row $row): string => $row->text('name'), $left),
        );
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRemovesOneThousandLinesAtOnce(string $server): void
    {
        $base = self::withManyLines($server);

        $rows = new OldRows('locks', 'name', 'ends_at');

        self::assertTrue($rows->removeBatch($base->transaction));
        self::assertSame(24, self::countLocks($base));
        self::assertFalse($rows->removeBatch($base->transaction));
        self::assertSame(0, self::countLocks($base));
    }

    /** 1,024 old lines: `transaction_locks` has as many. */
    private static function withManyLines(string $server): TestDatabase
    {
        return TestDatabase::withCrates($server)
            ->prepare(self::ADD . "SELECT CONCAT('l', slot), 'a', '2026-01-01 00:00:00' FROM transaction_locks");
    }

    private static function add(TestDatabase $base, string $name, string $end): void
    {
        $base->transaction->run(static fn(): int => $base->transaction->execute(
            self::ADD . 'VALUES (?, ?, ?)',
            $name,
            'a',
            $base->transaction->currentTime()->modify($end),
        ));
    }

    private static function countLocks(TestDatabase $base): int
    {
        return count($base->reads()->rows('SELECT name FROM locks'));
    }
}

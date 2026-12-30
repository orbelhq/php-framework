<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Orbel\Cache\DatabaseStore;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class DatabaseStoreTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesTheOldLinesAway(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $store = new DatabaseStore($base->connection, $base->transaction);
        $store->write('old', 'text', 60);
        $base->prepare("UPDATE cache SET ends_at = '2026-01-01 00:00:00'");
        $store->write('new', 'text', 60);

        DatabaseStore::oldRows()->removeBatch($base->transaction);

        $rows = $base->reads()->rows('SELECT name FROM cache');
        self::assertSame(['new'], array_map(static fn($row): string => $row->text('name'), $rows));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGoesOnWhenTheDatabaseFails(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $store = new DatabaseStore($base->connection, $base->transaction);
        $base->prepare('DROP TABLE cache');
        $logs = Reader::ofTheLogs();

        $store->write('best-sellers', 'text', 60);

        self::assertSame([null, null], [$store->read('best-sellers'), $store->takeTurn('best-sellers', 1)]);
        self::assertSame(array_fill(0, 3, 'cache.failed'), array_column($logs->lines(), 'event.name'));
    }
}

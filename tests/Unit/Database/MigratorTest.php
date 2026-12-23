<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\Migrator;
use Orbel\Tests\Contracts\MigratorContract;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Override;

final class MigratorTest extends MigratorContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open('sqlite::memory:', '');
    }

    public function testAFileThatFailsLeavesNothingOfItself(): void
    {
        $this->write('0002_broken', 'CREATE TABLE note_links (id INTEGER); INSERT INTO nowhere VALUES (1);');

        try {
            $this->migrator->migrate();
        } catch (DatabaseException) {
        }

        self::assertSame([], $this->database->select("SELECT * FROM sqlite_master WHERE name = 'note_links'"));
    }

    public function testItStopsWhenAnotherProcessMigratesForTooLong(): void
    {
        $this->expectExceptionObject(
            new DatabaseException('Another process has been applying the migrations for too long.'),
        );

        new Migrator(new Database(new MysqlOnSqlite(hasLock: false)), '')->migrate();
    }
}

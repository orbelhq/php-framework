<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Tables;
use Orbel\Database\Database;
use Orbel\Domain\TakenException;
use Orbel\Tests\Contracts\Note;
use Orbel\Tests\Contracts\TableContract;
use Orbel\Tests\Fixtures\PostgresOnSqlite;
use Orbel\Tests\Fixtures\RacedSqlite;
use Override;
use PDOException;

final class TableTest extends TableContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open('sqlite::memory:', '');
    }

    public function testAValueThatAnotherRequestTookMeanwhileIsTaken(): void
    {
        $race = new RacedSqlite("INSERT INTO notes (title, pinned) VALUES ('a', FALSE)");
        $race->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, title TEXT UNIQUE, pinned BOOLEAN)');
        $notes = new Tables(new Database($race))->of(Note::class);

        self::assertRefused(new TakenException('title'), static fn(): Note => $notes->create(['title' => 'a']));
    }

    public function testAUniqueColumnThatTheModelDoesNotNameIsAFaultOfTheCode(): void
    {
        $this->database->runScript('CREATE UNIQUE INDEX one_level ON notes (level)');
        $this->notes->create(['title' => 'a', 'level' => 1]);
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed: notes.level');

        $this->notes->create(['title' => 'b', 'level' => 1]);
    }

    public function testPostgresqlGivesTheIdOfTheNewRow(): void
    {
        $server = new PostgresOnSqlite();
        $server->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, title TEXT UNIQUE, pinned BOOLEAN)');

        self::assertSame(1, new Tables(new Database($server))->of(Note::class)->create([
            'title' => 'a',
            'pinned' => false,
        ])->id);
    }

    /**
     * SQLite has no lock of a row, so it refuses the statement that asks for one: it was asked.
     */
    public function testARuleLocksItsRowOnAServer(): void
    {
        $server = new PostgresOnSqlite();
        $server->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, title TEXT UNIQUE, pinned BOOLEAN)');

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('near "FOR": syntax error');

        new Tables(new Database($server))->of(Note::class)->change(1, static fn(): array => []);
    }
}

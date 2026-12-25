<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\Migrator;
use Orbel\Filesystem\Folders;
use Override;

/**
 * How the migrations are applied, on each engine.
 */
abstract class MigratorContract extends SqlTestCase
{
    protected string $folder;

    protected Migrator $migrator;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir() . '/orbel-migrations-' . bin2hex(random_bytes(4));
        Folders::create($this->folder, Folders::PRIVATE_FOLDER);
        $this->write('0001_create_notes', "CREATE TABLE notes (id {$this->id()}, title VARCHAR(20) NOT NULL);");
        $this->migrator = $this->migratorOf($this->database);
    }

    protected function migratorOf(Database $database): Migrator
    {
        return new Migrator($database, $this->folder);
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        Folders::remove($this->folder);
    }

    public function testEachFileIsAppliedOnceInTheOrderOfItsName(): void
    {
        self::assertSame(['0001_create_notes.sql'], $this->migrator->migrate());
        self::assertSame([], $this->migrator->migrate());

        $this->write('0003_add_second', "INSERT INTO notes (title) VALUES ('second');");
        $this->write('0002_add_first', "INSERT INTO notes (title) VALUES ('first');");

        self::assertSame(['0002_add_first.sql', '0003_add_second.sql'], $this->migrator->migrate());
        self::assertSame(
            ['first', 'second'],
            array_column($this->database->select('SELECT title FROM notes ORDER BY id'), 'title'),
        );
    }

    public function testTheStatusSaysWhenEachFileWasApplied(): void
    {
        self::assertSame([null], array_values($this->migrator->status()));
        $this->migrator->migrate();

        self::assertMatchesRegularExpression(
            '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/',
            (string) ($this->migrator->status()['0001_create_notes.sql'] ?? null),
        );
    }

    public function testAnErasedDatabaseIsMigratedAgain(): void
    {
        $link = 'CREATE TABLE note_links (note_id INT, FOREIGN KEY (note_id) REFERENCES notes (id));';
        $this->write('0002_link', $link);
        $files = ['0001_create_notes.sql', '0002_link.sql'];

        self::assertSame($files, $this->migrator->migrate());
        $this->database->erase();
        self::assertSame($files, $this->migrator->migrate());
        $this->database->erase();
        $this->database->erase();
        self::assertSame($files, $this->migrator->migrate());
    }

    public function testAFileThatFailsIsNamedAndNotRecorded(): void
    {
        $this->write('0002_broken', 'INSERT INTO nowhere VALUES (1);');

        try {
            $this->migrator->migrate();
            self::fail('The second file should fail.');
        } catch (DatabaseException $error) {
            self::assertStringStartsWith('Migration "0002_broken.sql" failed: SQLSTATE', $error->getMessage());
        }

        self::assertNull($this->migrator->status()['0002_broken.sql'] ?? null);
        self::assertNotNull($this->migrator->status()['0001_create_notes.sql'] ?? null);
    }

    protected function write(string $name, string $sql): void
    {
        file_put_contents($this->folder . '/' . $name . '.sql', $sql);
    }

    public function testAFileThatSaysSoRunsOutsideATransaction(): void
    {
        $this->write('0002_index', "-- orbel:no-transaction\n{$this->indexAlone()}");

        self::assertSame(['0001_create_notes.sql', '0002_index.sql'], $this->migrator->migrate());
        self::assertSame([], $this->migrator->migrate());
    }

    /**
     * A statement that the database refuses in a transaction, when it has one.
     */
    protected function indexAlone(): string
    {
        return $this->database->driver() === 'pgsql'
            ? 'CREATE INDEX CONCURRENTLY notes_title ON notes (title);'
            : 'CREATE INDEX notes_title ON notes (title);';
    }
}

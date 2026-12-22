<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Database;
use Orbel\Database\Migrator;
use Orbel\Database\Sql;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Override;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What PostgreSQL and MySQL do differently from SQLite, reproduced on SQLite.
 */
final class DatabaseDriversTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-pg-migrations-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testOnPostgresAnInsertReadsTheIdItReturns(): void
    {
        $db = new Database(self::postgres());
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT)');
        $db->execute('CREATE TABLE logs (name TEXT)');

        self::assertSame(1, $db->insert('tags', ['name' => 'php']));
        self::assertSame(2, $db->insert('tags', ['name' => 'go']));
        self::assertSame(0, $db->insert('logs', ['name' => 'no id']));
    }

    public function testOnPostgresAMigrationIsRecordedInTheSameTransaction(): void
    {
        $directory = $this->directory;
        mkdir($directory);
        file_put_contents($directory . '/0001_create_tags.sql', 'CREATE TABLE tags (id INTEGER PRIMARY KEY);');
        $db = new Database(self::postgres());

        self::assertSame(['0001_create_tags.sql'], new Migrator($db, $directory)->migrate());
        self::assertSame([], new Migrator($db, $directory)->migrate());
    }

    public function testABooleanIsWrittenAsOneOrZero(): void
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, pinned INTEGER)');
        $db->insert('tags', ['pinned' => false]);
        $db->insert('tags', ['pinned' => true]);

        self::assertSame([['pinned' => 0], ['pinned' => 1]], $db->select('SELECT pinned FROM tags ORDER BY id'));
        self::assertSame([['id' => 1]], $db->select('SELECT id FROM tags WHERE pinned = ?', [false]));
    }

    public function testATransactionThatTheServerAlreadyCommittedEndsWithoutError(): void
    {
        $db = new Database(new MysqlOnSqlite());

        $result = $db->transaction(static function (Database $db): string {
            $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY)');

            return 'done';
        });

        self::assertSame('done', $result);
    }

    public function testAnErrorAfterTheServerCommittedIsTheOneThrown(): void
    {
        $db = new Database(new MysqlOnSqlite());

        $this->expectExceptionObject(new RuntimeException('migration failed'));

        $db->transaction(static function (Database $db): never {
            $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY)');

            throw new RuntimeException('migration failed');
        });
    }

    public function testAReadThatLocksItsRowTakesTheLockOfEachDriver(): void
    {
        self::assertSame(
            ['', ' FOR NO KEY UPDATE', ' FOR UPDATE'],
            array_map(Sql::forUpdate(...), ['sqlite', 'pgsql', 'mysql']),
        );
    }

    public function testARowOfDefaultValuesIsInsertedOnEachDriver(): void
    {
        foreach ([new PDO('sqlite::memory:'), self::postgres(), new MysqlOnSqlite()] as $pdo) {
            $db = new Database($pdo);
            $db->execute("CREATE TABLE notes (id INTEGER PRIMARY KEY, title TEXT NOT NULL DEFAULT 'untitled')");

            self::assertSame(1, $db->insert('notes', []));
            self::assertSame([['title' => 'untitled']], $db->select('SELECT title FROM notes'));
        }
    }

    private static function postgres(): PDO
    {
        // SQLite understands INSERT ... RETURNING, as PostgreSQL does.
        return new class ('sqlite::memory:') extends PDO {
            #[Override]
            public function getAttribute(int $attribute): mixed
            {
                return $attribute === PDO::ATTR_DRIVER_NAME ? 'pgsql' : parent::getAttribute($attribute);
            }
        };
    }
}

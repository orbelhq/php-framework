<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Database;
use Orbel\Database\Migrator;
use Orbel\Filesystem\Folders;
use Override;
use PDO;
use PDOException;
use PDOStatement;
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
        $db = new Database(self::mysql());

        $result = $db->transaction(static function (Database $db): string {
            $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY)');

            return 'done';
        });

        self::assertSame('done', $result);
    }

    public function testAnErrorAfterTheServerCommittedIsTheOneThrown(): void
    {
        $db = new Database(self::mysql());

        $this->expectExceptionObject(new RuntimeException('migration failed'));

        $db->transaction(static function (Database $db): never {
            $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY)');

            throw new RuntimeException('migration failed');
        });
    }

    public function testARowOfDefaultValuesIsInsertedOnEachDriver(): void
    {
        foreach ([new PDO('sqlite::memory:'), self::postgres(), self::mysql()] as $pdo) {
            $db = new Database($pdo);
            $db->execute("CREATE TABLE notes (id INTEGER PRIMARY KEY, title TEXT NOT NULL DEFAULT 'untitled')");

            self::assertSame(1, $db->insert('notes', []));
            self::assertSame([['title' => 'untitled']], $db->select('SELECT title FROM notes'));
        }
    }

    private static function mysql(): PDO
    {
        // MySQL commits the open transaction by itself before CREATE, ALTER and DROP.
        return new class ('sqlite::memory:') extends PDO {
            #[Override]
            public function exec(string $statement): int|false
            {
                if ($this->inTransaction() && str_starts_with($statement, 'CREATE')) {
                    $this->commit();
                }

                return parent::exec($statement);
            }

            #[Override]
            public function getAttribute(int $attribute): mixed
            {
                return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : parent::getAttribute($attribute);
            }

            /**
             * MySQL writes a row of default values `() VALUES ()`, and refuses the `DEFAULT VALUES` of SQLite.
             *
             * @param array<mixed> $options
             */
            #[Override]
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                if (str_contains($query, 'DEFAULT VALUES')) {
                    throw new PDOException('MySQL has no DEFAULT VALUES.');
                }

                return parent::prepare(str_replace(' () VALUES ()', ' DEFAULT VALUES', $query), $options);
            }
        };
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

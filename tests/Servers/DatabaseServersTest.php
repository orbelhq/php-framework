<?php

declare(strict_types=1);

namespace Orbel\Tests\Servers;

use Orbel\Config\Env;
use Orbel\Data\SqlTable;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\Migrator;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * Runs on a real PostgreSQL or MySQL server, reached with the DB_* variables of the environment: the "Database
 * servers" job of the CI starts one. `vendor/bin/phpunit tests/Servers`
 */
final class DatabaseServersTest extends TestCase
{
    private Database $db;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->db = Database::fromEnv(new Env(getenv()));
        $this->db->execute('DROP TABLE IF EXISTS tags');
        $this->db->execute('DROP TABLE IF EXISTS migrations');
        $this->directory = sys_get_temp_dir() . '/orbel-servers-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        $id = getenv('DB_CONNECTION') === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        file_put_contents(
            $this->directory . '/0001_create_tags.sql',
            "CREATE TABLE tags (id {$id}, name VARCHAR(80) NOT NULL UNIQUE, pinned BOOLEAN NOT NULL);",
        );
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testMigrationsAreAppliedOnceAndRecorded(): void
    {
        $migrator = new Migrator($this->db, $this->directory);

        self::assertSame(['0001_create_tags.sql'], $migrator->migrate());
        self::assertSame([], $migrator->migrate());
        self::assertNotNull($migrator->status()['0001_create_tags.sql']);
    }

    public function testRowsKeepTheirIdAndBooleans(): void
    {
        new Migrator($this->db, $this->directory)->migrate();

        self::assertSame(1, $this->db->insert('tags', ['name' => 'php', 'pinned' => false]));
        self::assertSame(2, $this->db->insert('tags', ['name' => 'go', 'pinned' => true]));
        self::assertSame(
            [['name' => 'go']],
            $this->db->select('SELECT name FROM tags WHERE pinned = ?', [true]),
        );
    }

    public function testARowOfDefaultValuesIsInserted(): void
    {
        $id = getenv('DB_CONNECTION') === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        $this->db->execute('DROP TABLE IF EXISTS notes');
        $this->db->execute("CREATE TABLE notes (id {$id}, title VARCHAR(20) NOT NULL DEFAULT 'untitled')");

        self::assertSame(1, $this->db->insert('notes', []));
        self::assertSame([['title' => 'untitled']], $this->db->select('SELECT title FROM notes'));
        $this->db->execute('DROP TABLE notes');
    }

    public function testAUniqueValueTakenTwiceIsAConflict(): void
    {
        new Migrator($this->db, $this->directory)->migrate();
        $tags = new SqlTable($this->db, 'tags');
        $tags->insert(['name' => 'php', 'pinned' => false]);

        $this->expectExceptionObject(new HttpException(409, SqlTable::CONFLICT));
        $tags->insert(['name' => 'php', 'pinned' => true]);
    }

    public function testAFailingMigrationIsNotRecorded(): void
    {
        file_put_contents($this->directory . '/0002_broken.sql', 'INSERT INTO nowhere VALUES (1);');
        $migrator = new Migrator($this->db, $this->directory);

        try {
            $migrator->migrate();
            self::fail('The second file should fail.');
        } catch (DatabaseException $error) {
            self::assertStringStartsWith('Migration "0002_broken.sql" failed: SQLSTATE', $error->getMessage());
            self::assertNull($migrator->status()['0002_broken.sql']);
            self::assertNotNull($migrator->status()['0001_create_tags.sql']);
        }
    }

    public function testAConnectionThatTheServerClosedIsOpenedAgain(): void
    {
        $isMysql = getenv('DB_CONNECTION') === 'mysql';
        [$session] = $this->db->select($isMysql ? 'SELECT CONNECTION_ID() AS id' : 'SELECT pg_backend_pid() AS id');
        $close = $isMysql ? 'KILL %d' : 'SELECT pg_terminate_backend(%d, 5000)';
        Database::fromEnv(new Env(getenv()))->execute(sprintf($close, Database::idOf($session)));

        $this->db->recheck();

        self::assertCount(1, $this->db->select('SELECT 1 AS one'));
    }
}

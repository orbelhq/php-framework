<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Closure;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Orbel\Tests\Fixtures\ServerOnSqlite;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseTest extends TestCase
{
    private Database $database;

    #[Override]
    protected function setUp(): void
    {
        $this->database = Database::open('sqlite::memory:', '');
        $this->database->runScript('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT, pinned INTEGER)');
    }

    public function testAStatementBindsItsValues(): void
    {
        $insert = 'INSERT INTO tags (name, pinned) VALUES (?, ?)';

        self::assertSame(1, $this->database->run($insert, ["a'b", false]));
        self::assertSame(1, $this->database->run($insert, ['c', true]));
        self::assertSame(2, $this->database->lastId());
        self::assertSame(2, $this->database->run('UPDATE tags SET pinned = :pinned', ['pinned' => true]));
        self::assertSame(
            [['id' => 1, 'name' => "a'b", 'pinned' => 1]],
            $this->database->select('SELECT * FROM tags WHERE name = ?', ["a'b"]),
        );
    }

    /**
     * As a text, an integer would be greater than any count.
     */
    public function testAnIntegerIsComparedWithWhatTheDatabaseComputes(): void
    {
        $this->database->run('INSERT INTO tags (name, pinned) VALUES (?, ?), (?, ?)', ['php', 1, 'go', 0]);
        $sql = 'SELECT COUNT(*) AS count FROM tags HAVING COUNT(*) > %s AND MAX(pinned) = %s';

        self::assertSame([['count' => 2]], $this->database->select(sprintf($sql, '?', '?'), [1, true]));
        self::assertSame([['count' => 2]], $this->database->select(sprintf($sql, ':few', ':pinned'), [
            'few' => 1,
            'pinned' => true,
        ]));
        self::assertSame([], $this->database->select(sprintf($sql, '?', '?'), [2, true]));
    }

    public function testMysqlTakesANameWrittenTwice(): void
    {
        $database = new Database(new MysqlOnSqlite());
        $rows = $database->select('SELECT :name AS one, :name AS two, :names AS three', ['name' => 1, 'names' => 2]);

        self::assertEquals([['one' => 1, 'two' => 1, 'three' => 2]], $rows);
    }

    public function testRowsStayAssociativeWhenThePdoChangesItsFetchMode(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_OBJ);

        self::assertSame([['one' => 1]], new Database($pdo)->select('SELECT 1 AS one'));
    }

    public function testErasingSqliteLeavesNothingAndItsForeignKeysOn(): void
    {
        $this->database->runScript(<<<'SQL'
            CREATE TABLE teams (id INTEGER PRIMARY KEY AUTOINCREMENT, lead_id INTEGER REFERENCES users (id));
            CREATE TABLE users (id INTEGER PRIMARY KEY, team_id INTEGER REFERENCES teams (id));
            INSERT INTO teams (id) VALUES (1); INSERT INTO users VALUES (1, 1); UPDATE teams SET lead_id = 1;
            CREATE VIEW leads AS SELECT lead_id FROM teams; CREATE VIRTUAL TABLE pages USING fts5(body);
            CREATE TABLE "a ""b""" (id INTEGER);
            SQL);
        $this->database->erase();

        self::assertSame([], $this->database->select(
            "SELECT name FROM sqlite_master WHERE name <> 'sqlite_sequence'",
        ));
        self::assertSame([['foreign_keys' => 1]], $this->database->select('PRAGMA foreign_keys'));
    }

    public function testATransactionGivesTheResultOfItsWork(): void
    {
        self::assertSame(3, $this->database->transaction(static fn(): int => 3));
        self::assertFalse($this->database->inTransaction());
    }

    public function testATransactionInsideAnotherJoinsIt(): void
    {
        $stop = static function (Database $database): never {
            $database->transaction(self::add(...));
            self::assertTrue($database->inTransaction());

            throw new RuntimeException('stop');
        };

        self::assertSame('stop', self::failure(fn(): mixed => $this->database->transaction($stop)));
        self::assertSame([], $this->database->select('SELECT * FROM tags'));
    }

    public function testATransactionThatTheServerAlreadyCommittedEndsWithoutError(): void
    {
        $database = new Database(new MysqlOnSqlite());
        $create = static fn(Database $database): null => $database->runScript('CREATE TABLE tags (id INTEGER)');
        $fail = static function (Database $database): never {
            $database->runScript('CREATE TABLE posts (id INTEGER)');

            throw new RuntimeException('migration failed');
        };

        $database->transaction($create);
        self::assertFalse($database->inTransaction());
        self::assertSame('migration failed', self::failure(static fn(): mixed => $database->transaction($fail)));
    }

    public function testAServerCommitsAndRollsBack(): void
    {
        $database = new Database(new MysqlOnSqlite());
        $database->runScript('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT)');
        $database->transaction(self::add(...));
        self::assertSame([['name' => 'php']], $database->select('SELECT name FROM tags'));
        $fail = static function (Database $database): never {
            self::add($database);

            throw new RuntimeException('stop');
        };

        self::assertSame('stop', self::failure(static fn(): mixed => $database->transaction($fail)));
        self::assertSame([['name' => 'php']], $database->select('SELECT name FROM tags'));
    }

    public function testAConnectionToAnotherDatabaseRunsTheSqlOfTheProject(): void
    {
        $database = new Database(new ServerOnSqlite('oci', 'app'));
        $select = static fn(Database $database): array => $database->select('SELECT 1 AS one');

        self::assertSame('oci', $database->driver());
        self::assertSame([['one' => 1]], $database->transaction($select));
    }

    public function testOrbelWritesNoSqlForAnotherDatabase(): void
    {
        $this->expectExceptionObject(
            new DatabaseException('Orbel speaks to SQLite, PostgreSQL and MySQL, not to "oci".'),
        );

        new Database(new ServerOnSqlite('oci', 'app'))->identifier('tags');
    }

    #[TestWith(['tags; DROP TABLE tags'])]
    #[TestWith(["name\n"])]
    #[TestWith(['1st'])]
    #[TestWith([''])]
    public function testOnlyAPlainNameIsAnIdentifier(string $name): void
    {
        $this->expectExceptionObject(
            new DatabaseException(sprintf('"%s" is not a valid table or column name.', $name)),
        );

        $this->database->identifier($name);
    }

    private static function add(Database $database): int
    {
        return $database->run("INSERT INTO tags (name) VALUES ('php')");
    }

    /**
     * @param Closure(): mixed $work
     */
    private static function failure(Closure $work): string
    {
        try {
            $work();
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }

        return '';
    }
}

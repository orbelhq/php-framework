<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\SqlTable;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Http\HttpException;
use Orbel\Http\Page;
use Override;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SqlTableTest extends TestCase
{
    private Database $db;

    private SqlTable $table;

    #[Override]
    protected function setUp(): void
    {
        $this->db = new Database(new PDO('sqlite::memory:'));
        $this->db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $this->table = new SqlTable($this->db, 'tags');
    }

    public function testItStoresRowsWithTheirId(): void
    {
        self::assertSame(['id' => 1, 'name' => 'new'], $this->table->insert(['id' => 9, 'name' => 'new']));
        self::assertSame(['id' => 1, 'name' => 'sale'], $this->table->update(1, ['name' => 'sale']));
        self::assertSame(['id' => 1, 'name' => 'sale'], $this->table->update(1, []));
        self::assertSame([['id' => 1, 'name' => 'sale']], $this->table->paginate(new Page(1, 20))->items);
        self::assertTrue($this->table->delete(1));
        self::assertNull($this->table->find(1));
    }

    public function testRowsWithTheSameSortValueFollowTheirId(): void
    {
        $this->table->insert(['name' => 'b']);
        $this->table->insert(['name' => 'a']);
        $this->table->insert(['name' => 'b']);
        $this->table->insert(['name' => 'b']);
        $ids = static fn(array $rows): array => array_column($rows, 'id');

        $this->db->execute('CREATE INDEX tags_name ON tags (name)');

        self::assertSame([1, 3, 4, 2], $ids($this->table->paginate(new Page(1, 20), ['sort' => '-name'])->items));
        self::assertSame([2, 1, 3, 4], $ids($this->table->paginate(new Page(1, 20), ['sort' => 'name'])->items));
        self::assertSame([4, 3, 2, 1], $ids($this->table->paginate(new Page(1, 20), ['sort' => '-id'])->items));
    }

    public function testAnArrayIsStoredAsJson(): void
    {
        self::assertSame(['id' => 1, 'name' => '["a",{"b":1}]'], $this->table->insert(['name' => ['a', ['b' => 1]]]));
        self::assertSame(['id' => 1, 'name' => '[]'], $this->table->update(1, ['name' => []]));
    }

    public function testATableNameThatIsNotAnIdentifierIsRefused(): void
    {
        $message = '"tags; DROP TABLE tags" is not a valid table or column name.';
        $this->expectExceptionObject(new DatabaseException($message));

        new SqlTable(new Database(new PDO('sqlite::memory:')), 'tags; DROP TABLE tags');
    }

    public function testATableWithoutAnIdPrimaryKeyIsRefusedOnInsert(): void
    {
        $this->db->execute('CREATE TABLE notes (id INTEGER, name TEXT)');
        $message = 'The row inserted in "notes" is stored but cannot be read back: the table needs an integer "id" '
            . 'primary key.';

        try {
            new SqlTable($this->db, 'notes')->insert(['name' => 'a']);
            self::fail('A table without an id key is refused.');
        } catch (DatabaseException $error) {
            self::assertSame($message, $error->getMessage());
        }

        self::assertSame([['id' => null, 'name' => 'a']], $this->db->select('SELECT * FROM notes'));
    }

    public function testAMissingRowIsNull(): void
    {
        self::assertNull($this->table->update(1, ['name' => 'sale']));
        self::assertFalse($this->table->delete(1));
    }

    public function testFindManyReadsTheRowsOfTheIdsInOneQuery(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            $this->table->insert(['name' => $name]);
        }

        self::assertSame(
            [1 => ['id' => 1, 'name' => 'a'], 3 => ['id' => 3, 'name' => 'c']],
            $this->table->findMany([3, 1, 9]),
        );
        self::assertSame([], $this->table->findMany([]));
    }

    public function testAnInsertRefusedByAConstraintIsAConflict(): void
    {
        $labels = $this->uniqueLabels();
        $labels->insert(['name' => 'php']);

        $this->expectExceptionObject(new HttpException(409, SqlTable::CONFLICT));
        $labels->insert(['name' => 'php']);
    }

    public function testItInsertsManyRowsAtOnce(): void
    {
        $this->table->insertMany([['name' => 'php'], ['id' => 9, 'name' => 'go']]);
        $this->table->insertMany([]);

        self::assertSame(
            [1 => ['id' => 1, 'name' => 'php'], 2 => ['id' => 2, 'name' => 'go']],
            $this->table->findMany([1, 2]),
        );
    }

    public function testRowsInsertedTogetherJoinTheOpenTransaction(): void
    {
        try {
            $this->db->transaction(function (): never {
                $this->table->insertMany([['name' => 'php']]);

                throw new RuntimeException('stop');
            });
        } catch (RuntimeException $error) {
            self::assertSame('stop', $error->getMessage());
        }

        self::assertSame([], $this->table->findMany([1]));
    }

    public function testRowsInsertedTogetherAreAllRefusedByAConflict(): void
    {
        $labels = $this->uniqueLabels();

        try {
            $labels->insertMany([['name' => 'php'], ['name' => 'php']]);
            self::fail('Two equal names are refused.');
        } catch (HttpException $error) {
            self::assertSame(409, $error->status);
        }

        self::assertSame([], $labels->findMany([1]));
    }

    public function testAnUpdateRefusedByAConstraintIsAConflict(): void
    {
        $labels = $this->uniqueLabels();
        $labels->insert(['name' => 'php']);
        $labels->insert(['name' => 'go']);

        $this->expectExceptionObject(new HttpException(409, SqlTable::CONFLICT));
        $labels->update(2, ['name' => 'php']);
    }

    public function testADeleteRefusedByAForeignKeyIsAConflict(): void
    {
        $this->db->execute('PRAGMA foreign_keys = ON');
        $this->db->execute('CREATE TABLE posts (id INTEGER PRIMARY KEY, tag_id INTEGER REFERENCES tags (id))');
        $this->table->insert(['name' => 'php']);
        $this->db->insert('posts', ['tag_id' => 1]);

        $this->expectExceptionObject(new HttpException(409, SqlTable::CONFLICT));
        $this->table->delete(1);
    }

    public function testAnotherDatabaseErrorIsNotAConflict(): void
    {
        $this->expectException(PDOException::class);
        $this->table->insert(['color' => 'red']);
    }

    private function uniqueLabels(): SqlTable
    {
        $this->db->execute('CREATE TABLE labels (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE)');

        return new SqlTable($this->db, 'labels');
    }
}

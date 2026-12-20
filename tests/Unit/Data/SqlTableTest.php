<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\SqlTable;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Http\Page;
use PDO;
use PHPUnit\Framework\TestCase;

final class SqlTableTest extends TestCase
{
    private SqlTable $table;

    protected function setUp(): void
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $this->table = new SqlTable($db, 'tags');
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
}

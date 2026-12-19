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
        self::assertSame([['id' => 1, 'name' => 'sale']], $this->table->page(new Page(1, 20))->items);
        self::assertTrue($this->table->delete(1));
        self::assertNull($this->table->find(1));
    }

    public function testAMissingRowIsNull(): void
    {
        self::assertNull($this->table->update(1, ['name' => 'sale']));
        self::assertFalse($this->table->delete(1));
    }

    public function testItRefusesAnInvalidTableName(): void
    {
        $this->expectException(DatabaseException::class);
        new SqlTable(new Database(new PDO('sqlite::memory:')), 'tags; DROP TABLE tags');
    }
}

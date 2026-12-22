<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\SqlTable;
use Orbel\Database\Database;
use Orbel\Domain\Page;
use Orbel\Http\HttpException;
use Orbel\Tests\Fixtures\Int4OnSqlite;
use Override;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * A value beyond the range of its column, such as an id over 2,147,483,647 in an INTEGER column of PostgreSQL.
 */
final class SqlTableRangeTest extends TestCase
{
    private const int TOO_LARGE = 9_999_999_999;

    private Database $db;

    private SqlTable $table;

    #[Override]
    protected function setUp(): void
    {
        $db = new Database(new Int4OnSqlite());
        $this->db = $db;
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT NOT NULL, rank INTEGER)');
        $this->table = new SqlTable($db, 'tags');
        $this->table->insert(['name' => 'php']);
    }

    public function testAReadBeyondTheRangeOfAColumnMatchesNoRow(): void
    {
        $page = $this->table->paginate(new Page(), ['rank' => self::TOO_LARGE]);
        $one = [1 => ['id' => 1, 'name' => 'php', 'rank' => null]];

        self::assertNull($this->table->find(self::TOO_LARGE));
        self::assertSame($one, $this->table->findMany([1, self::TOO_LARGE, -self::TOO_LARGE]));
        self::assertSame([], $this->table->findMany([self::TOO_LARGE]));
        self::assertSame([[], 0], [$page->records, $page->pages->total]);
        self::assertSame([], $this->table->firstRows(1, ['rank' => self::TOO_LARGE]));
    }

    public function testTheRowsAtTheEdgesOfTheRangeAreFound(): void
    {
        $this->db->execute("INSERT INTO tags (id, name) VALUES (2147483647, 'max'), (-2147483648, 'min')");

        $rows = $this->table->findMany([2_147_483_647, -2_147_483_648, self::TOO_LARGE]);

        self::assertSame([-2_147_483_648, 2_147_483_647], array_keys($rows));
    }

    public function testAnIdBeyondTheRangeOfTheIdColumnHoldsNoRowToChangeOrDelete(): void
    {
        self::assertNull($this->table->update(self::TOO_LARGE, ['name' => 'go']));
        self::assertFalse($this->table->delete(self::TOO_LARGE));
    }

    public function testAWriteBeyondTheRangeOfAColumnIsUnprocessable(): void
    {
        $this->expectExceptionObject(new HttpException(422, SqlTable::UNFIT_VALUE));

        $this->table->update(1, ['rank' => self::TOO_LARGE]);
    }

    public function testAnotherErrorOfAReadReachesTheCaller(): void
    {
        $this->expectException(PDOException::class);

        $this->table->paginate(new Page(), ['color' => 'red']);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\SqlTable;
use Orbel\Data\Storage;
use Orbel\Data\Table;
use Orbel\Database\Database;
use Orbel\Domain\Page;
use Orbel\Tests\Fixtures\QueryLog;
use Orbel\Tests\Fixtures\TableFile;
use Orbel\Validation\Validator;
use Override;
use PHPUnit\Framework\TestCase;

final class FirstRowsTest extends TestCase
{
    private const array ROWS = [['name' => 'b'], ['name' => 'a'], ['name' => 'b']];

    private QueryLog $log;

    private Database $db;

    private SqlTable $table;

    #[Override]
    protected function setUp(): void
    {
        $this->log = new QueryLog();
        $this->db = new Database($this->log);
        $this->db->execute('CREATE TABLE categories (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $this->table = new SqlTable($this->db, 'categories');
        $this->table->insertMany(self::ROWS);
    }

    public function testTheFirstRowsOfASqlTableComeInOneQueryEachWithoutACount(): void
    {
        $queries = count($this->log->queries);

        self::assertSame(
            [['id' => 3, 'name' => 'b'], ['id' => 1, 'name' => 'b']],
            $this->table->firstRows(2, ['name' => 'b', 'sort' => '-id']),
        );
        self::assertSame([], $this->table->firstRows(1, ['name' => 'c']));
        self::assertCount($queries + 2, $this->log->queries);
        self::assertStringNotContainsString('COUNT(', implode(' ', $this->log->queries));
    }

    public function testUniqueReadsTheTableInOneQuery(): void
    {
        $table = $this->table;
        $validator = new Validator(static fn(string $name): Table => $table);
        $queries = count($this->log->queries);

        $input = $validator->validate(['name' => 'a'], ['name' => 'unique:categories'], 2);

        self::assertSame(['name' => 'a'], $input->all());
        self::assertCount($queries + 1, $this->log->queries);
        self::assertContains('SELECT * FROM categories WHERE name = ? ORDER BY id LIMIT 2', $this->log->queries);
        self::assertStringNotContainsString('COUNT(', implode(' ', $this->log->queries));
    }

    public function testTheFirstModelOfARepositoryReadsOneRow(): void
    {
        $db = $this->db;
        $categories = new CategoryRepository(new Storage('', static fn(): Database => $db));
        $queries = count($this->log->queries);

        $first = $categories->first(['name' => 'b']);

        self::assertSame([1, 'b'], [$first?->id, $first?->name]);
        self::assertCount($queries + 1, $this->log->queries);
        self::assertContains('SELECT * FROM categories WHERE name = ? ORDER BY id LIMIT 1', $this->log->queries);
    }

    public function testAJsonTableGivesTheFirstRowsOfASqlTable(): void
    {
        $query = ['name' => 'b', 'sort' => '-id'];
        $rows = self::jsonFirstRows(101, $query);

        self::assertSame([['id' => 3, 'name' => 'b'], ['id' => 1, 'name' => 'b']], $rows);
        self::assertSame($rows, $this->table->firstRows(101, $query));
        self::assertSame([$rows[0]], self::jsonFirstRows(1, $query));
    }

    public function testANullFilterKeepsTheRowsWithoutTheValue(): void
    {
        $this->db->execute('ALTER TABLE categories ADD COLUMN parent TEXT');
        $this->table->update(1, ['parent' => 'a']);
        $query = ['parent' => null, 'name' => 'b'];

        self::assertSame([['id' => 3, 'name' => 'b', 'parent' => null]], $this->table->firstRows(5, $query));
        self::assertSame(1, $this->table->paginate(new Page(), $query)->pages->total);
        self::assertSame([1, 3], array_column(self::jsonFirstRows(5, $query), 'id'));
    }

    /**
     * The first rows of a JSON table that holds the rows of the SQL table of setUp().
     *
     * @param positive-int $limit
     * @param array<string, mixed> $query
     *
     * @return list<array<array-key, mixed>>
     */
    private static function jsonFirstRows(int $limit, array $query): array
    {
        $file = new TableFile(self::ROWS);

        try {
            return ($file->tables())('categories')->firstRows($limit, $query);
        } finally {
            $file->remove();
        }
    }
}

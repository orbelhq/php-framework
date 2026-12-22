<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Config\Env;
use Orbel\Data\SqlTable;
use Orbel\Database\Database;
use Orbel\Domain\Page;
use Orbel\Domain\RefusedException;
use Orbel\Http\HttpException;
use Orbel\Validation\StoredRow;
use Orbel\Validation\ValidationException;
use Orbel\Validation\Validator;
use Override;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Lists, filters, references and deletes of a resource on a real PostgreSQL or MySQL server, reached with the DB_*
 * variables of the environment. `vendor/bin/phpunit server-tests`
 */
final class SqlTableServersTest extends TestCase
{
    private Database $db;

    private SqlTable $tags;

    #[Override]
    protected function setUp(): void
    {
        $this->db = Database::fromEnv(new Env(getenv()));
        $this->dropTables();
        $id = getenv('DB_CONNECTION') === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        $this->db->execute("CREATE TABLE tags (id {$id}, name VARCHAR(80) NOT NULL UNIQUE, pinned BOOLEAN NOT NULL)");
        $this->db->execute(
            "CREATE TABLE posts (id {$id}, tag_id INT NOT NULL, FOREIGN KEY (tag_id) REFERENCES tags (id))",
        );
        $this->tags = new SqlTable($this->db, 'tags');

        foreach (['c', 'a', 'e', 'b', 'd'] as $index => $name) {
            $this->tags->insert(['name' => $name, 'pinned' => $index % 2 === 0]);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->dropTables();
    }

    private function dropTables(): void
    {
        $this->db->execute('DROP TABLE IF EXISTS posts');
        $this->db->execute('DROP TABLE IF EXISTS tags');
    }

    public function testAListIsSortedAndCutInPages(): void
    {
        $first = $this->tags->paginate(new Page(1, 2), ['sort' => '-name']);
        $last = $this->tags->paginate(new Page(3, 2), ['sort' => '-name']);

        self::assertSame(['e', 'd'], array_column($first->records, 'name'));
        self::assertSame(['a'], array_column($last->records, 'name'));
        self::assertSame(5, $first->pages->total);
        self::assertSame(['page' => 3, 'per_page' => 2, 'total' => 5, 'last_page' => 3], $last->pages->meta());
    }

    public function testTheFirstRowsFollowTheFiltersAndTheSort(): void
    {
        $rows = $this->tags->firstRows(2, ['pinned' => true, 'sort' => '-name']);

        self::assertSame(['e', 'd'], array_column($rows, 'name'));
    }

    public function testAnIdBeyondItsColumnMatchesNoRowAndIsRefusedOnWrite(): void
    {
        self::assertNull($this->tags->find(9_999_999_999));
        self::assertSame([], $this->tags->firstRows(1, ['id' => 9_999_999_999]));
        self::assertNull($this->tags->update(9_999_999_999, ['name' => 'z']));
        self::assertFalse($this->tags->delete(9_999_999_999));

        $this->expectExceptionObject(new HttpException(422, SqlTable::UNFIT_VALUE));
        new SqlTable($this->db, 'posts')->insert(['tag_id' => 9_999_999_999]);
    }

    public function testATextTooLongForItsColumnIsUnprocessable(): void
    {
        $this->expectExceptionObject(new HttpException(422, SqlTable::UNFIT_VALUE));

        $this->tags->insert(['name' => str_repeat('n', 81), 'pinned' => false]);
    }

    /**
     * PostgreSQL refuses it with SQLSTATE 22021, a 422; MySQL with an error outside class 22, which stays an error
     * of the database.
     */
    public function testATextThatTheDatabaseCannotEncodeIsRefused(): void
    {
        $this->expectException(getenv('DB_CONNECTION') === 'mysql' ? PDOException::class : HttpException::class);
        $this->expectExceptionMessageMatches('/SQLSTATE\[HY000\]|' . preg_quote(SqlTable::UNFIT_VALUE, '/') . '/');

        $this->tags->insert(['name' => "A\xffB", 'pinned' => false]);
    }

    public function testRowsOfTheSameValueKeepTheOrderOfTheirId(): void
    {
        $list = $this->tags->paginate(new Page(1, 5), ['sort' => 'pinned']);

        self::assertSame(['a', 'b', 'c', 'e', 'd'], array_column($list->records, 'name'));
    }

    public function testAFilterKeepsTheRowsOfItsValue(): void
    {
        $pinned = $this->tags->paginate(new Page(), ['pinned' => true]);
        $named = $this->tags->paginate(new Page(), ['name' => 'b']);

        self::assertSame(['c', 'e', 'd'], array_column($pinned->records, 'name'));
        self::assertSame(['b'], array_column($named->records, 'name'));
    }

    public function testManyRowsAreReadAtOnceByTheirId(): void
    {
        self::assertSame(['c', 'e'], array_column($this->tags->findMany([1, 3, 99]), 'name'));
        self::assertSame([1, 3], array_keys($this->tags->findMany([3, 1])));
    }

    public function testExistsTakesOnlyTheIdOfAStoredRow(): void
    {
        $validator = new Validator(fn(string $table): SqlTable => new SqlTable($this->db, $table));
        $rules = ['tag_id' => 'required|integer|exists:tags'];

        self::assertSame(['tag_id' => 2], $validator->validate(['tag_id' => 2], $rules)->all());

        $list = ['tags' => 'array|max:9', 'tags.*.tag_id' => 'integer|exists:tags'];
        $tags = ['tags' => [['tag_id' => 3], ['tag_id' => 1], ['tag_id' => 3]]];
        self::assertSame($tags, $validator->validate($tags, $list)->all());

        $this->expectException(ValidationException::class);
        $validator->validate(['tag_id' => 99], $rules);
    }

    public function testARowThatAForeignKeyPointsToCannotBeDeleted(): void
    {
        new SqlTable($this->db, 'posts')->insert(['tag_id' => 1]);

        self::assertTrue($this->tags->delete(2));

        $this->expectExceptionObject(new RefusedException(SqlTable::CONFLICT));
        $this->tags->delete(1);
    }

    public function testAnUpdateGivesBackTheRowOrNothing(): void
    {
        self::assertSame('z', $this->tags->update(1, ['name' => 'z'])['name'] ?? null);
        self::assertNull($this->tags->update(99, ['name' => 'y']));
        self::assertFalse($this->tags->delete(99));
    }

    public function testANullFilterKeepsTheRowsWithoutTheValue(): void
    {
        $this->db->execute('ALTER TABLE tags ADD COLUMN note VARCHAR(80) NULL');
        $this->tags->update(2, ['note' => 'read']);

        $rows = $this->tags->firstRows(5, ['note' => null, 'pinned' => false]);

        self::assertSame(['b'], array_column($rows, 'name'));
    }

    public function testARowTakesTheTypesOfItsRules(): void
    {
        $this->db->execute('ALTER TABLE tags ADD COLUMN weight NUMERIC(6, 2), ADD COLUMN words JSON');
        $row = $this->tags->update(1, ['weight' => 12.5, 'words' => ['a', 'b']]);
        $rules = ['pinned' => 'boolean', 'weight' => 'numeric', 'words' => 'array'];

        self::assertSame(
            ['id' => 1, 'name' => 'c', 'pinned' => true, 'weight' => 12.5, 'words' => ['a', 'b']],
            new StoredRow($rules)->typed($row ?? []),
        );
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Closure;
use LogicException;
use Orbel\Data\JsonTable;
use Orbel\Data\SqlTable;
use Orbel\Data\Table;
use Orbel\Database\Database;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Orbel\Tests\Fixtures\Int4OnSqlite;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Table::change() gives a row to a function and writes the values it returns, in one step.
 */
final class TableChangeTest extends TestCase
{
    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-table-change-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    /**
     * @return iterable<string, array{Closure(string): Table}>
     */
    public static function tables(): iterable
    {
        yield 'a JSON file' => [static fn(string $folder): Table => new JsonTable($folder . '/tags.json')];

        yield 'SQLite' => [static fn(): Table => new SqlTable(self::database(new PDO('sqlite::memory:')), 'tags')];

        yield 'MySQL' => [static fn(): Table => new SqlTable(self::database(new MysqlOnSqlite()), 'tags')];
    }

    /**
     * @param Closure(string): Table $table
     */
    #[Test]
    #[DataProvider('tables')]
    public function theFunctionReceivesTheRowAndItsValuesAreWritten(Closure $table): void
    {
        $tags = $this->tags($table);
        $renamed = static fn(array $row): array => ['id' => 9, 'name' => 'sale', 'labels' => [$row['name']]];
        $expected = ['id' => 1, 'name' => 'sale', 'labels' => ['new']];

        self::assertSame($expected, self::decoded($tags->change(1, $renamed) ?? []));
        self::assertSame($expected, self::decoded($tags->find(1) ?? []));
    }

    /**
     * @param Closure(string): Table $table
     */
    #[Test]
    #[DataProvider('tables')]
    public function noValueWritesNothingAndGivesTheRowBack(Closure $table): void
    {
        $tags = $this->tags($table);

        self::assertSame(['id' => 1, 'name' => 'new'], self::named($tags->change(1, static fn(): array => [])));
    }

    /**
     * @param Closure(string): Table $table
     */
    #[Test]
    #[DataProvider('tables')]
    public function anUnknownRowIsNull(Closure $table): void
    {
        $refuse = static fn(): array => throw new HttpException(500, 'The function was called.');

        self::assertNull($this->tags($table)->change(2, $refuse));
    }

    #[Test]
    public function mysqlLocksTheRowThatItChangesInATransaction(): void
    {
        $pdo = new MysqlOnSqlite();
        $tags = new SqlTable(self::database($pdo), 'tags');
        $tags->insert(['name' => 'new']);

        $inTransaction = static fn(): array => ['name' => $pdo->inTransaction() ? 'in a transaction' : 'alone'];

        self::assertSame('in a transaction', $tags->change(1, $inTransaction)['name'] ?? null);
        self::assertSame(1, $pdo->lockingReads);
    }

    #[Test]
    public function aChangeInAnOpenTransactionIsUndoneWithIt(): void
    {
        $db = self::database(new PDO('sqlite::memory:'));
        $tags = new SqlTable($db, 'tags');
        $tags->insert(['name' => 'new']);

        try {
            $db->transaction(self::renamedThenRefused($tags));
        } catch (LogicException) {
            self::assertSame(['id' => 1, 'name' => 'new', 'labels' => null], $tags->find(1));
        }
    }

    #[Test]
    public function aChangeInAnOpenTransactionIsStoredWithIt(): void
    {
        $db = self::database(new PDO('sqlite::memory:'));
        $tags = new SqlTable($db, 'tags');
        $tags->insert(['name' => 'new']);

        $db->transaction(static fn(): ?array => $tags->change(1, static fn(): array => ['name' => 'sale']));

        self::assertSame(['id' => 1, 'name' => 'sale', 'labels' => null], $tags->find(1));
    }

    #[Test]
    public function anIdBeyondItsColumnIsNoRow(): void
    {
        $tags = new SqlTable(self::database(new Int4OnSqlite()), 'tags');

        self::assertNull($tags->change(9_999_999_999, static fn(): array => ['name' => 'sale']));
    }

    #[Test]
    public function aValueThatAConstraintRefusesAnswers409AndIsNotWritten(): void
    {
        $tags = $this->tags(self::checked(...));

        try {
            $tags->change(1, static fn(): array => ['name' => '']);
            self::fail('The empty name was stored.');
        } catch (HttpException $error) {
            self::assertSame(409, $error->status);
        }

        self::assertSame(['id' => 1, 'name' => 'new'], $tags->find(1));
    }

    /**
     * @param Closure(string): Table $table
     */
    private function tags(Closure $table): Table
    {
        $tags = $table($this->folder);
        $tags->insert(['name' => 'new']);

        return $tags;
    }

    /**
     * A transaction that renames the tag, then fails.
     *
     * @return Closure(): never
     */
    private static function renamedThenRefused(SqlTable $tags): Closure
    {
        return static function () use ($tags): never {
            $tags->change(1, static fn(): array => ['name' => 'sale']);

            throw new LogicException('The transaction failed after the change.');
        };
    }

    /**
     * A table whose names may not be empty.
     */
    private static function checked(): Table
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute("CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT CHECK (name <> ''))");

        return new SqlTable($db, 'tags');
    }

    private static function database(PDO $pdo): Database
    {
        $db = new Database($pdo);
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT NOT NULL, labels TEXT)');

        return $db;
    }

    /**
     * The row with its labels as a list, whether the table keeps them as JSON text or as they are.
     *
     * @param array<array-key, mixed> $row
     *
     * @return array<array-key, mixed>
     */
    private static function decoded(array $row): array
    {
        $labels = $row['labels'] ?? null;

        return is_string($labels) ? array_replace($row, ['labels' => json_decode($labels)]) : $row;
    }

    /**
     * @param array<array-key, mixed>|null $row
     *
     * @return array<array-key, mixed>|null
     */
    private static function named(?array $row): ?array
    {
        return $row === null ? null : array_intersect_key($row, ['id' => 0, 'name' => 0]);
    }
}

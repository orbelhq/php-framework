<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Migration;

use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Persistence\Row;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigrationsTest extends TestCase
{
    private const string SHELVES = "CREATE TABLE shelves (id VARCHAR(36) PRIMARY KEY);\n";

    private const string FIRST = '20990101_000000_create_shelves.sql';

    private const string SECOND = '20990102_000000_create_labels.sql';

    private const string FULL = 'CREATE TABLE migrations (name VARCHAR(255), steps BIGINT CHECK (steps < 1));';

    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/project_' . bin2hex(random_bytes(6));
        mkdir("{$this->root}/migrations", recursive: true);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAppliesEachFileOnceInItsOrder(string $server): void
    {
        $base = TestDatabase::empty($server);
        $this->write(self::SECOND, 'CREATE TABLE labels (id VARCHAR(36) PRIMARY KEY REFERENCES shelves (id));');
        $this->write(self::FIRST, 'CREATE TABLE shelves (id VARCHAR(36) PRIMARY KEY);');
        self::assertTrue($this->migrations($base)->arePending($base->connection));

        self::assertSame([self::FIRST, self::SECOND], $this->apply($base));
        self::assertSame([], $this->apply($base));
        self::assertFalse($this->migrations($base)->arePending($base->connection));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNamesABrokenFileThenGoesOnOnceItIsRepaired(string $server): void
    {
        $base = TestDatabase::empty($server);
        $this->write(self::FIRST, self::SHELVES . 'CREATE TABLE labels (id VARCHAR(36) PRIMARY;');
        self::assertStringStartsWith(self::FIRST . ': ', $this->refusal($base));

        $this->write(self::FIRST, self::SHELVES . 'CREATE TABLE labels (id VARCHAR(36) PRIMARY KEY);');

        self::assertContains(self::FIRST, $this->apply($base));
        self::assertSame([], $base->reads()->rows('SELECT shelves.id FROM shelves, labels'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsAFileWrittenOnWindows(string $server): void
    {
        $base = TestDatabase::empty($server);
        $this->write(self::FIRST, "CREATE TABLE shelves (id BIGINT);\r\nCREATE TABLE labels (id BIGINT);\r");

        self::assertContains(self::FIRST, $this->apply($base));
        self::assertSame([], $base->reads()->rows('SELECT shelves.id FROM shelves, labels'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWritesALineOnceWhenItWasCutAfterIt(string $server): void
    {
        $base = TestDatabase::empty($server);
        $line = self::SHELVES . "INSERT INTO shelves (id) VALUES ('a');\n";
        $this->write(self::FIRST, $line . $this->cut($base) . ';');
        self::assertNotSame('', $this->refusal($base));
        $this->write(self::FIRST, "{$line}INSERT INTO shelves (id) VALUES ('b');");

        self::assertSame([self::FIRST], $this->apply($base));
        self::assertCount(2, $base->reads()->rows('SELECT id FROM shelves'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsNoLineWhenItCannotRecordItsStatement(string $server): void
    {
        $base = TestDatabase::empty($server)->prepare(self::SHELVES)->prepare(self::FULL);
        $this->write(self::FIRST, "INSERT INTO shelves (id) VALUES ('a');");

        self::assertNotSame('', $this->refusal($base));
        self::assertSame([], $base->reads()->rows('SELECT id FROM shelves'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesEachTimeATableThatIsAlreadyThere(string $server): void
    {
        $base = TestDatabase::empty($server)->prepare(self::SHELVES);
        $this->write(self::FIRST, self::SHELVES);

        $first = $this->refusal($base);

        self::assertStringStartsWith(self::FIRST . ': ', $first);
        self::assertSame($first, $this->refusal($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsNoLineOfAStatementThatFails(string $server): void
    {
        $base = TestDatabase::empty($server);
        $this->write(self::FIRST, self::SHELVES);
        $this->apply($base);
        $this->write(self::SECOND, "INSERT INTO shelves (id) VALUES ('b'), ('b');");

        self::assertStringStartsWith(self::SECOND, $this->refusal($base));
        self::assertSame([], $base->reads()->rows('SELECT id FROM shelves'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresTheTextsOfAFileAsTheyAreWritten(string $server): void
    {
        $base = TestDatabase::empty($server);
        $text = "Send TEXT now;\n-- Ann";
        $this->write(self::FIRST, "CREATE TABLE notes (body TEXT);\nINSERT INTO notes (body) VALUES ('{$text}');");

        $this->apply($base);

        self::assertSame($text, array_first($base->reads()->rows('SELECT body FROM notes'))?->text('body'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSortsInTheSameWayATypeWrittenInSmallLetters(string $server): void
    {
        $base = TestDatabase::empty($server);
        $this->write(self::FIRST, <<<'SQL'
            CREATE TABLE towns (name varchar(20), note VARCHAR(20));
            INSERT INTO towns (name, note) VALUES ('b', 'b'), ('Z', 'Z');
            SQL);
        $this->apply($base);
        $order = static fn(string $sql): array => array_map(
            static fn(Row $row): string => $row->text('name'),
            $base->reads()->rows($sql),
        );

        self::assertSame(['Z', 'b'], $order('SELECT name FROM towns ORDER BY name'));
        self::assertSame(['Z', 'b'], $order('SELECT name FROM towns ORDER BY note'));
    }

    public function testHasALineForEachSlot(): void
    {
        $rows = TestDatabase::withCrates('sqlite:')->reads()->rows('SELECT slot FROM transaction_locks ORDER BY slot');

        self::assertSame(range(0, 1_023), array_map(static fn(Row $row): int => $row->integer('slot'), $rows));
    }

    /** SQLite has no connection to cut: an error undoes as much. */
    private function cut(TestDatabase $base): string
    {
        return match ($base->connection->engine->name()) {
            'mysql' => 'KILL CONNECTION_ID()',
            'postgresql' => 'SELECT pg_terminate_backend(pg_backend_pid())',
            default => 'SELECT an_unknown_function()',
        };
    }

    private function refusal(TestDatabase $base): string
    {
        try {
            $this->apply($base);
        } catch (RuntimeException $refusal) {
            return $refusal->getMessage();
        }

        self::fail('The file is accepted.');
    }

    private function write(string $file, string $sql): void
    {
        file_put_contents("{$this->root}/migrations/{$file}", "{$sql}\n");
    }

    private function migrations(TestDatabase $base): Migrations
    {
        return Migrations::of($base->connection, new MigrationFolder($this->root, [], []));
    }

    /** @return list<string> */
    private function apply(TestDatabase $base): array
    {
        $names = [];
        $this->migrations($base)->run(static function (string $name) use (&$names): void {
            $names[] = $name;
        });

        return $names;
    }
}

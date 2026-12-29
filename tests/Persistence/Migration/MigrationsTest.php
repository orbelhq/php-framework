<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Migration;

use LogicException;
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

        self::assertSame([self::FIRST, self::SECOND], array_slice($this->apply($base), -2));
        self::assertSame([], $this->apply($base));
        self::assertFalse($this->migrations($base)->arePending($base->connection));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNamesABrokenFileThenGoesOnOnceItIsRepaired(string $server): void
    {
        $base = TestDatabase::empty($server);
        $this->write(self::FIRST, self::SHELVES . 'CREATE TABLE labels (id VARCHAR(36) PRIMARY;');

        try {
            $this->apply($base);
            self::fail('The file is broken.');
        } catch (RuntimeException $refusal) {
            self::assertStringStartsWith(self::FIRST . ': ', $refusal->getMessage());
        }

        $this->write(self::FIRST, self::SHELVES . 'CREATE TABLE labels (id VARCHAR(36) PRIMARY KEY);');

        self::assertContains(self::FIRST, $this->apply($base));
        self::assertSame([], $base->reads()->rows('SELECT shelves.id FROM shelves, labels'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesOnlyTheFilesForItsDatabase(string $server): void
    {
        $base = TestDatabase::empty($server);

        foreach (['mysql', 'postgresql', 'sqlite'] as $name) {
            $this->write("20990101_000000_create_{$name}.{$name}.sql", "CREATE TABLE for_{$name} (id BIGINT);");
        }

        $engine = $base->connection->engine->name();

        self::assertSame(["20990101_000000_create_{$engine}.{$engine}.sql"], array_slice($this->apply($base), 3));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAProjectMadeForAnotherDatabase(string $server): void
    {
        $base = TestDatabase::empty($server);
        $other = $base->connection->engine->name() === 'mysql' ? 'sqlite' : 'mysql';
        mkdir("{$this->root}/migrations/{$other}");

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("This project is made for {$other}");

        $this->migrations($base);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAMissingFolder(string $server): void
    {
        rmdir("{$this->root}/migrations");

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The folder {$this->root}/migrations does not exist.");

        $this->migrations(TestDatabase::empty($server));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsAFileWrittenOnWindows(string $server): void
    {
        $base = TestDatabase::empty($server);
        $this->write(self::FIRST, "CREATE TABLE shelves (id BIGINT);\r\nCREATE TABLE labels (id BIGINT);\r");

        self::assertContains(self::FIRST, $this->apply($base));
        self::assertSame([], $base->reads()->rows('SELECT shelves.id FROM shelves, labels'));
    }

    public function testHasALineForEachSlot(): void
    {
        $rows = TestDatabase::withCrates('sqlite:')->reads()->rows('SELECT slot FROM locks ORDER BY slot');

        self::assertSame(range(0, 1_023), array_map(static fn(Row $row): int => $row->integer('slot'), $rows));
    }

    private function write(string $file, string $sql): void
    {
        file_put_contents("{$this->root}/migrations/{$file}", "{$sql}\n");
    }

    private function migrations(TestDatabase $base): Migrations
    {
        $folders = [MigrationFolder::ofTheKernel(), MigrationFolder::ofTheProject($this->root)];

        return Migrations::of($base->connection, $folders);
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

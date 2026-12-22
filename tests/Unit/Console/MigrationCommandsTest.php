<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Commands\MakeMigrationCommand;
use Orbel\Console\Commands\MigrateCommand;
use Orbel\Console\Commands\MigrateStatusCommand;
use Orbel\Console\Output;
use Orbel\Database\DatabaseException;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Override;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MigrationCommandsTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-migrations-' . bin2hex(random_bytes(4));
        mkdir($this->project);
        file_put_contents($this->project . '/.env', 'DB_DATABASE=' . $this->project . '/database.sqlite');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testMakeMigrationNumbersTheFilesInOrder(): void
    {
        $make = new MakeMigrationCommand($this->project);

        self::assertSame(
            "Created: database/migrations/0001_create_orders.sql\nWrite its SQL, then run orbel migrate.\n",
            $this->execute($make, ['create_orders']),
        );
        file_put_contents($this->project . '/database/migrations/0007_create_tags.sql', '');
        $printed = Json::decode($this->execute($make, ['add_total_to_orders', '--json']));

        self::assertSame(['database/migrations/0008_add_total_to_orders.sql'], $printed['files']);
        self::assertStringStartsWith(
            '-- add_total_to_orders:',
            (string) file_get_contents($this->project . '/database/migrations/0008_add_total_to_orders.sql'),
        );
    }

    #[TestWith(['CreateOrders'])]
    #[TestWith(["create_orders\n"])]
    public function testMakeMigrationRefusesANameThatIsNotSnakeCase(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->execute(new MakeMigrationCommand($this->project), [$name]);
    }

    public function testStatusWithoutMigrationsSaysSo(): void
    {
        $status = new MigrateStatusCommand($this->project);

        self::assertSame("No migration in database/migrations.\n", $this->execute($status, []));
    }

    public function testStatusListsAppliedAndPendingFiles(): void
    {
        $status = new MigrateStatusCommand($this->project);
        $this->migrateOneOfTwo();

        $migrations = Json::decode($this->execute($status, ['--json']))['migrations'];
        self::assertIsArray($migrations);
        self::assertCount(2, $migrations);
        self::assertSame(['name' => '0002_create_orders.sql', 'applied_at' => null], $migrations[1]);
        self::assertMatchesRegularExpression(
            '/^Applied  0001_create_tags\.sql    \d{4}-\d\d-\d\d \d\d:\d\d:\d\d\nPending  0002_create_orders\.sql\n$/',
            $this->execute($status, []),
        );
    }

    public function testMigrateListsTheAppliedFilesAsJson(): void
    {
        mkdir($this->project . '/database/migrations', 0o777, true);
        file_put_contents(
            $this->project . '/database/migrations/0001_create_tags.sql',
            'CREATE TABLE tags (id INTEGER PRIMARY KEY);',
        );
        $migrate = new MigrateCommand($this->project);

        self::assertSame(['applied' => ['0001_create_tags.sql']], Json::decode($this->execute($migrate, ['--json'])));
        self::assertSame(['applied' => []], Json::decode($this->execute($migrate, ['--json'])));
    }

    public function testARelativeDatabaseIsAFileOfTheProject(): void
    {
        file_put_contents($this->project . '/.env', 'DB_DATABASE=database.sqlite');
        $this->migrateOneOfTwo();

        self::assertFileExists($this->project . '/database.sqlite');
        $status = $this->execute(new MigrateStatusCommand($this->project), []);

        self::assertStringContainsString('0001_create_tags.sql', $status);
    }

    public function testWithoutDbDatabaseTheMigrationsStayInTheStorageFolder(): void
    {
        file_put_contents($this->project . '/.env', '');
        $this->migrateOneOfTwo();

        self::assertSame("Applied: 0002_create_orders.sql\n", $this->execute(new MigrateCommand($this->project), []));
        self::assertFileExists($this->project . '/storage/database.sqlite');
    }

    public function testAFailingMigrationIsNamedWithTheErrorOfTheDatabase(): void
    {
        $error = $this->failingRun();

        self::assertStringStartsWith('Migration "0003_broken.sql" failed: SQLSTATE[HY000]', $error->getMessage());
        self::assertInstanceOf(PDOException::class, $error->getPrevious());
    }

    public function testTheMigrationsBeforeAFailingOneStayApplied(): void
    {
        $this->failingRun();

        $status = $this->execute(new MigrateStatusCommand($this->project), []);
        self::assertMatchesRegularExpression('/Applied  0002_create_orders\.sql +\d{4}-/', $status);
        self::assertStringContainsString('Pending  0003_broken.sql', $status);
    }

    /**
     * @param list<string> $argv
     */
    private function execute(Command $command, array $argv): string
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        self::assertSame(0, $command->run(Arguments::parse($argv), new Output($stream)));
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    /**
     * The error of a run whose third file fails, after a second file that applies.
     */
    private function failingRun(): DatabaseException
    {
        $this->migrateOneOfTwo();
        file_put_contents($this->project . '/database/migrations/0003_broken.sql', 'CREATE TABL tags (id INTEGER);');

        try {
            $this->execute(new MigrateCommand($this->project), []);
        } catch (DatabaseException $error) {
            return $error;
        }

        self::fail('The third file should fail.');
    }

    /**
     * Two migrations: the first applied, the second pending.
     */
    private function migrateOneOfTwo(): void
    {
        mkdir($this->project . '/database/migrations', 0o777, true);
        file_put_contents(
            $this->project . '/database/migrations/0001_create_tags.sql',
            'CREATE TABLE tags (id INTEGER PRIMARY KEY);',
        );
        $this->execute(new MigrateCommand($this->project), []);
        file_put_contents(
            $this->project . '/database/migrations/0002_create_orders.sql',
            'CREATE TABLE orders (id INTEGER PRIMARY KEY);',
        );
    }
}

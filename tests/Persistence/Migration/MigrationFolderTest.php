<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Migration;

use LogicException;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Migration\Migration;
use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigrationFolderTest extends TestCase
{
    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/project_' . bin2hex(random_bytes(6));
        mkdir("{$this->root}/migrations", recursive: true);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesOnlyTheFilesForItsDatabase(string $server): void
    {
        foreach (['mysql', 'postgresql', 'sqlite'] as $name) {
            $this->write("20990101_000000_create_{$name}.{$name}.sql", "CREATE TABLE for_{$name} (id BIGINT);");
        }

        $engine = TestDatabase::empty($server)->connection->engine->name();

        $names = array_column($this->read($server), 'name');
        self::assertSame(["20990101_000000_create_{$engine}.{$engine}.sql"], $names);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAProjectMadeForAnotherDatabase(string $server): void
    {
        $other = TestDatabase::empty($server)->connection->engine->name() === 'mysql' ? 'sqlite' : 'mysql';
        mkdir("{$this->root}/migrations/{$other}");

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("This project is made for {$other}");

        $this->read($server);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAMissingFolder(string $server): void
    {
        rmdir("{$this->root}/migrations");

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The folder {$this->root}/migrations does not exist.");

        $this->read($server);
    }

    #[TestWith([TableModel::TransactionLocks, 'orbel update'], 'what every project uses')]
    #[TestWith([TableModel::RateLimits, 'orbel update'], 'the limits')]
    #[TestWith([TableModel::IdempotencyKeys, 'orbel add idempotency'], 'the idempotency')]
    #[TestWith([TableModel::FeatureFlags, 'orbel add feature-flags'], 'the features')]
    #[TestWith([TableModel::UserSessions, 'orbel add auth'], 'the sessions')]
    public function testNamesTheCommandThatWritesAMissingFile(TableModel $model, string $command): void
    {
        $folder = new MigrationFolder($this->root, [$model], []);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("its table is not in migrations/. Run: {$command} ");

        $folder->read(TestDatabase::empty('sqlite:')->connection->engine);
    }

    public function testLendsATableThatTheProjectDoesNotHold(): void
    {
        $lent = [TableModel::UserSessions, TableModel::Cache];
        $this->write('20990101_000000_create_cache.sql', 'CREATE TABLE cache (id BIGINT);');
        $folder = new MigrationFolder($this->root, $lent, $lent);

        $files = $folder->read(TestDatabase::empty('sqlite:')->connection->engine);

        self::assertSame(
            ['create_user_sessions.sql', '20990101_000000_create_cache.sql'],
            array_column($files, 'name'),
        );
    }

    public function testAcceptsATableOfTheCoreWrittenForOneDatabase(): void
    {
        $this->write('20990101_000000_create_feature_flags.sqlite.sql', 'CREATE TABLE shelves (id BIGINT);');
        $folder = new MigrationFolder($this->root, [TableModel::FeatureFlags], []);

        self::assertCount(1, $folder->read(TestDatabase::empty('sqlite:')->connection->engine));
    }

    public function testNamesTheFileThatItCannotRead(): void
    {
        $this->write('20990101_000000_add_notes.sql', "SELECT '" . str_repeat("''", 2_000_000) . "'");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('20990101_000000_add_notes.sql: A text of this migration is too long');

        new MigrationFolder($this->root, [], [])
            ->read(DatabaseUrl::engine('DATABASE_URL', 'postgresql://ann@127.0.0.1/orbel', ['127.0.0.1:5432']));
    }

    /** @param list<TableModel> $used */
    #[DataProvider('projects')]
    public function testAProjectHoldsTheFilesOfTheCoreAsTheyAre(string $project, array $used): void
    {
        $stubs = __DIR__ . '/../../../src/Persistence/Migration/stubs';

        foreach ($used as $model) {
            $copies = (array) glob(__DIR__ . "/../../{$project}/migrations/*_{$model->value}");

            self::assertFileEquals("{$stubs}/{$model->value}", implode('', $copies));
        }
    }

    /** @return iterable<string, array{string, list<TableModel>}> */
    public static function projects(): iterable
    {
        $always = [TableModel::TransactionLocks, TableModel::RateLimits, TableModel::Locks, TableModel::ScheduledTasks];
        $withSessions = [
            ...$always,
            TableModel::UserSessions,
            TableModel::SessionRevocations,
            TableModel::SessionStore,
            TableModel::PendingSignIns,
            TableModel::MfaEnrollments,
        ];

        yield 'the project of the tests' => ['Persistence/Warehouse', TableModel::cases()];
        yield 'the witness' => ['Witness', [...$always, TableModel::IdempotencyKeys, TableModel::FeatureFlags]];
        yield 'the witness with users' => ['Witness/accounts', $withSessions];
        yield 'the witness with badges' => ['Witness/badges', $withSessions];
        yield 'the witness of the order' => ['Witness/request-order', $withSessions];
        yield 'the witness with background work' => ['Witness/jobs', [...$always, TableModel::BackgroundJobs]];
        yield 'the witness with schedules' => ['Witness/schedules', [...$always, TableModel::BackgroundJobs]];
    }

    private function write(string $file, string $sql): void
    {
        file_put_contents("{$this->root}/migrations/{$file}", $sql);
    }

    /** @return list<Migration> */
    private function read(string $server): array
    {
        return new MigrationFolder($this->root, [], [])->read(TestDatabase::empty($server)->connection->engine);
    }
}

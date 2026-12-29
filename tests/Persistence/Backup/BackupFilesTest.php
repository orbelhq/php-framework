<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use InvalidArgumentException;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Backup\Checksum;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Engine\Sqlite;
use Orbel\Persistence\Row;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BackupFilesTest extends TestCase
{
    /** Signs that a careless copy would change. */
    private const string TEXT = "Zoë's \"box\" \\ 📦\nsecond line";

    private string $folder = '';

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/backups_' . bin2hex(random_bytes(6));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testBringsBackEachRowInAnEmptyDatabase(string $server): void
    {
        $copy = $this->saved($server);
        $new = self::destination($server);

        self::backups($new)->restore($copy);

        $rows = $new->reads()->rows('SELECT name FROM feature_flags');
        self::assertSame([self::TEXT], array_map(static fn(Row $row): string => $row->text('name'), $rows));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesADatabaseThatIsThere(string $server): void
    {
        $copy = $this->saved($server);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already');

        self::backups(TestDatabase::withCrates($server))->restore($copy);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesACopyThatWasCut(string $server): void
    {
        $copy = $this->saved($server);
        file_put_contents($copy, substr((string) file_get_contents($copy), 0, -200));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(G6)');

        self::backups(self::destination($server))->restore($copy);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAnEmptyCopy(string $server): void
    {
        $copy = $this->saved($server);
        file_put_contents($copy, '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(G6)');

        self::backups(self::destination($server))->restore($copy);
    }

    public function testRefusesAFileThatIsNotADatabase(): void
    {
        file_put_contents($this->folder, str_repeat('a holiday photo ', 100));

        $this->expectExceptionObject(new RuntimeException("{$this->folder} is damaged. Use another copy (G6)."));

        self::backups(self::destination('sqlite:'))->restore($this->folder);
    }

    public function testLetsNobodyElseReadACopy(): void
    {
        self::assertSame(0o600, fileperms($this->saved('sqlite:')) & 0o777);
    }

    public function testRefusesACopyThatIsNotThere(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"nowhere.db" is not a file.');

        self::backups(self::destination('sqlite:'))->restore('nowhere.db');
    }

    public function testSaysThatItCannotCreateTheFolder(): void
    {
        file_put_contents($this->folder, 'a file, not a folder');
        set_error_handler(static fn(): bool => true, E_WARNING);
        $this->expectExceptionObject(new RuntimeException("The folder {$this->folder}/week cannot be created."));

        try {
            self::backups(TestDatabase::withCrates('sqlite:'))->save("{$this->folder}/week");
        } finally {
            restore_error_handler();
        }
    }

    public function testSaysThatItCannotWriteTheDatabase(): void
    {
        $copy = $this->saved('sqlite:');
        set_error_handler(static fn(): bool => true, E_WARNING);
        $this->expectExceptionObject(new RuntimeException('/nowhere/app.db cannot be written.'));

        try {
            new BackupFiles(new Sqlite('/nowhere/app.db')->backup(), new MovingClock())->restore($copy);
        } finally {
            restore_error_handler();
        }
    }

    #[TestWith(['mysql://ann:secret@db.invalid/shop'])]
    #[TestWith(['postgresql://ann:secret@db.invalid/shop'])]
    public function testNeverSaysThePasswordWhenACopyFails(string $address): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', $address, []);

        try {
            new BackupFiles($engine->backup(), new MovingClock())->save($this->folder);
            self::fail('This machine does not exist.');
        } catch (RuntimeException $refusal) {
            self::assertStringNotContainsString('secret', $refusal->getMessage());
        }
    }

    public function testNeverWritesOverACopy(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::backups($base)->save($this->folder);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('app-20261229-100000.db is already there');

        self::backups($base)->save($this->folder);
    }

    public function testRefusesADatabaseThatLeftItsJournal(): void
    {
        $copy = $this->saved('sqlite:');
        $new = self::destination('sqlite:');
        $journal = substr($new->address, strlen('sqlite:')) . '-wal';
        file_put_contents($journal, 'the last changes');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("{$journal} is already there.");

        self::backups($new)->restore($copy);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesACopyThatChanged(string $server): void
    {
        $copy = $this->saved($server);
        $content = (string) file_get_contents($copy);
        file_put_contents($copy, substr_replace($content, str_repeat('x', 40), intdiv(strlen($content), 2), 40));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(G6)');

        self::backups(self::destination($server))->restore($copy);
    }

    /** SQLite finds nothing wrong in it. */
    public function testRefusesACopyWithAnotherTextInItsLines(): void
    {
        $copy = $this->saved('sqlite:');
        $content = (string) file_get_contents($copy);
        file_put_contents($copy, str_replace(self::TEXT, strrev(self::TEXT), $content));

        $this->expectExceptionObject(new RuntimeException("{$copy} is damaged. Use another copy (G6)."));

        self::backups(self::destination('sqlite:'))->restore($copy);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSaysWhatToDoWithACopyThatTheDatabaseRefuses(string $server): void
    {
        file_put_contents($this->folder, "CREATE TABLE half (id BIGINT);\nCREATE TABLE;\n");
        Checksum::append($this->folder);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(G6)');

        self::backups(self::destination($server))->restore($this->folder);
    }

    private function saved(string $server): string
    {
        $base = TestDatabase::withCrates($server);
        $sql = "INSERT INTO feature_flags (name, state, changed_at) VALUES (?, 'on', '2026-12-29 10:00:00')";
        $base->transaction->run(static fn(): int => $base->transaction->execute($sql, self::TEXT));

        return self::backups($base)->save($this->folder);
    }

    private static function destination(string $server): TestDatabase
    {
        $made = TestDatabase::empty($server);

        // An empty file is already a database for SQLite.
        if ($server === 'sqlite:') {
            unlink(substr($made->address, strlen($server)));
        }

        return $made;
    }

    private static function backups(TestDatabase $base): BackupFiles
    {
        return new BackupFiles($base->connection->engine->backup(), new MovingClock());
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use InvalidArgumentException;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Backup\BackupFolder;
use Orbel\Persistence\Backup\Checksum;
use Orbel\Persistence\Connection\DatabaseUrl;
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

        $this->backups($new)->restore(basename($copy));

        $rows = $new->reads()->rows('SELECT name FROM feature_flags');
        self::assertSame([self::TEXT], array_map(static fn(Row $row): string => $row->text('name'), $rows));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesADatabaseThatIsThere(string $server): void
    {
        $copy = $this->saved($server);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already');

        $this->backups(TestDatabase::withCrates($server))->restore(basename($copy));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesACopyThatWasCut(string $server): void
    {
        $copy = $this->saved($server);
        file_put_contents($copy, substr((string) file_get_contents($copy), 0, -200));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(G6)');

        $this->backups(self::destination($server))->restore(basename($copy));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAnEmptyCopy(string $server): void
    {
        $copy = $this->saved($server);
        file_put_contents($copy, '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(G6)');

        $this->backups(self::destination($server))->restore(basename($copy));
    }

    public function testLetsNobodyElseReadACopy(): void
    {
        self::assertSame(0o600, fileperms($this->saved('sqlite:')) & 0o777);
    }

    #[TestWith(['nowhere.db'], 'no such file')]
    #[TestWith(['../outside.db'], 'a file of another folder')]
    #[TestWith(['app-20261229-100000.sql'], 'a copy of MySQL')]
    public function testRefusesACopyThatItDoesNotShow(string $name): void
    {
        $this->added('app-20261229-100000.sql', 'for MySQL');
        file_put_contents(dirname($this->folder) . '/outside.db', 'outside');

        $this->expectExceptionObject(new InvalidArgumentException(
            "{$this->folder} has no copy \"{$name}\". The word restore alone shows those that are there (G6).",
        ));

        $this->backups(self::destination('sqlite:'))->restore($name);
    }

    public function testShowsTheCopiesOfItsDatabaseFromTheLastOne(): void
    {
        $names = ['app-20261228-100000.db', 'app-20261229-100000.db', 'app-20261229-100000.sql', 'notesdb'];

        foreach ($names as $name) {
            $this->added($name, 'a copy');
        }

        $shown = $this->backups(TestDatabase::empty('sqlite:'))->names();

        self::assertSame(['app-20261229-100000.db', 'app-20261228-100000.db'], $shown);
    }

    public function testShowsNoCopyBeforeTheFirstBackup(): void
    {
        self::assertSame([], $this->backups(TestDatabase::empty('sqlite:'))->names());
    }

    #[TestWith(['mysql://ann:secret@db.invalid/shop'])]
    #[TestWith(['postgresql://ann:secret@db.invalid/shop'])]
    public function testNeverSaysThePasswordWhenACopyFails(string $address): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', $address, []);

        try {
            new BackupFiles($engine->backup(), new BackupFolder($this->folder), new MovingClock())->save();
            self::fail('This machine does not exist.');
        } catch (RuntimeException $refusal) {
            self::assertStringNotContainsString('secret', $refusal->getMessage());
        }
    }

    public function testNeverWritesOverACopy(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $this->backups($base)->save();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('app-20261229-100000.db is already there');

        $this->backups($base)->save();
    }

    public function testDoesNotShowACopyBeforeItIsChecked(): void
    {
        $shown = null;
        $look = function () use (&$shown): void {
            $shown = $this->backups(TestDatabase::empty('sqlite:'))->names();
        };
        $files = new BackupFiles(new WrittenBackup($look), new BackupFolder($this->folder), new MovingClock());

        $files->save();

        self::assertSame([[], ['app-20261229-100000.db']], [$shown, $files->names()]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesACopyThatChanged(string $server): void
    {
        $copy = $this->saved($server);
        $content = (string) file_get_contents($copy);
        file_put_contents($copy, substr_replace($content, str_repeat('x', 40), intdiv(strlen($content), 2), 40));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(G6)');

        $this->backups(self::destination($server))->restore(basename($copy));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSaysWhatToDoWithACopyThatTheDatabaseRefuses(string $server): void
    {
        $destination = self::destination($server);
        $name = "half.{$destination->connection->engine->backup()->extension()}";
        Checksum::append($this->added($name, "CREATE TABLE half (id BIGINT);\nCREATE TABLE;\n"));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(G6)');

        $this->backups($destination)->restore($name);
    }

    private function added(string $name, string $content): string
    {
        $file = "{$this->folder}/{$name}";

        if (!is_dir($this->folder)) {
            mkdir($this->folder);
        }

        file_put_contents($file, $content);

        return $file;
    }

    private function saved(string $server): string
    {
        $base = TestDatabase::withCrates($server);
        $sql = "INSERT INTO feature_flags (name, state, changed_at) VALUES (?, 'on', '2026-12-29 10:00:00')";
        $base->transaction->run(static fn(): int => $base->transaction->execute($sql, self::TEXT));

        return $this->backups($base)->save();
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

    private function backups(TestDatabase $base): BackupFiles
    {
        return new BackupFiles($base->connection->engine->backup(), new BackupFolder($this->folder), new MovingClock());
    }
}

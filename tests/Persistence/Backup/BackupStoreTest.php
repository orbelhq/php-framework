<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use InvalidArgumentException;
use Orbel\Files\Filesystem\S3BackupStore;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Backup\BackupFolder;
use Orbel\Persistence\Backup\BackupStore;
use Orbel\Persistence\Backup\SqliteBackup;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Files\Filesystem\Buckets;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** The copies of a project that also sends them to another place. */
final class BackupStoreTest extends TestCase
{
    private const string NAME = 'app-20261229-100000.db';

    private string $folder = '';

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/backups_' . bin2hex(random_bytes(6));
    }

    public function testSendsTheCopyThatItKeeps(): void
    {
        $store = new MemoryBackupStore();

        $copy = $this->saved($store);

        self::assertSame([self::NAME => (string) file_get_contents($copy)], $store->copies);
    }

    public function testKeepsTheCopyThatIsNotSent(): void
    {
        $store = new S3BackupStore(Buckets::at(Service::closed()));

        try {
            $this->saved($store);
            self::fail('Nobody listens there.');
        } catch (RuntimeException $error) {
            $copy = "{$this->folder}/" . self::NAME;
            self::assertStringStartsWith("{$copy} is written and checked, but it is not on S3. ", $error->getMessage());
            self::assertStringContainsString('The call to S3 failed', $error->getMessage());
            self::assertFileExists($copy);
        }
    }

    public function testSendsOnceACopyThatIsMissingThere(): void
    {
        $this->added(self::NAME);
        $store = new MemoryBackupStore();
        $files = $this->backups($store);

        self::assertTrue($files->sendWhenMissing(self::NAME));
        self::assertSame([self::NAME], $store->names());
        self::assertFalse($files->sendWhenMissing(self::NAME));
    }

    public function testMissesNothingWithoutAnotherPlace(): void
    {
        $this->added(self::NAME);

        self::assertFalse($this->backups(null)->sendWhenMissing(self::NAME));
    }

    public function testNeitherKeepsNorSendsACopyThatIsRefused(): void
    {
        $store = new MemoryBackupStore();
        $refuse = static fn() => throw new RuntimeException('The copy is damaged.');
        $folder = new BackupFolder($this->folder);

        try {
            new BackupFiles(new WrittenBackup($refuse), $folder, new MovingClock(), $store)->save();
            self::fail('The copy is not refused.');
        } catch (RuntimeException) {
            self::assertSame([[], []], [glob("{$this->folder}/*"), $store->copies]);
        }
    }

    /** @param list<string> $names */
    #[TestWith([[self::NAME], 'has ' . self::NAME])]
    #[TestWith([[], 'has none'])]
    public function testNamesTheCopiesOfTheFolderWhileTheOtherPlaceIsDown(array $names, string $expected): void
    {
        array_walk($names, fn(string $name) => $this->added($name));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("{$this->folder} {$expected} (G6).");

        $this->backups(new S3BackupStore(Buckets::at(Service::closed())))->names();
    }

    public function testShowsOnceEachCopyOfBothPlaces(): void
    {
        $this->added(self::NAME);
        $this->added('app-20261227-100000.db');
        $names = [self::NAME, 'app-20261228-100000.db', 'app-20261228-100000.sql', 'other/app-20261226-100000.db'];

        $shown = $this->backups(new MemoryBackupStore(array_fill_keys($names, 'a copy')))->names();

        self::assertSame([self::NAME, 'app-20261228-100000.db', 'app-20261227-100000.db'], $shown);
    }

    public function testBringsBackACopyThatTheServerLost(): void
    {
        $store = new MemoryBackupStore();
        $copy = $this->saved($store);
        unlink($copy);
        $database = "{$this->folder}/new.db";

        $this->backups($store, $database)->restore(self::NAME);

        $sent = substr($store->copies[self::NAME] ?? '', 0, (int) filesize($database));
        self::assertStringEqualsFile($database, $sent);
        self::assertSame(0o600, fileperms($copy) & 0o777);
    }

    public function testBringsBackTheCopyOfTheFolderWhileTheOtherPlaceIsDown(): void
    {
        $this->saved(null);
        $database = "{$this->folder}/new.db";

        $this->backups(new S3BackupStore(Buckets::at(Service::closed())), $database)->restore(self::NAME);

        self::assertFileExists($database);
    }

    public function testKeepsNothingOfADamagedCopy(): void
    {
        $store = new MemoryBackupStore([self::NAME => 'SQLite format 3']);

        try {
            $this->backups($store)->restore(self::NAME);
            self::fail('The copy is not refused.');
        } catch (RuntimeException $refusal) {
            self::assertStringContainsString('is damaged. Use another copy (G6).', $refusal->getMessage());
            self::assertSame([], glob("{$this->folder}/*"));
        }
    }

    #[TestWith(['app-20261225-100000.db'], 'nowhere')]
    #[TestWith(['other/app-20261226-100000.db'], 'a file of something else')]
    public function testRefusesACopyThatItDoesNotShow(string $name): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            "{$this->folder} and S3 have no copy \"{$name}\". The word restore alone shows those that are there (G6).",
        ));

        $this->backups(new MemoryBackupStore(['other/app-20261226-100000.db' => 'a file']))->restore($name);
    }

    private function added(string $name): void
    {
        if (!is_dir($this->folder)) {
            mkdir($this->folder);
        }

        file_put_contents("{$this->folder}/{$name}", 'a copy');
    }

    private function saved(?BackupStore $store): string
    {
        $address = TestDatabase::withCrates('sqlite:')->address;

        $files = $this->backups($store, substr($address, strlen('sqlite:')));
        $copy = $files->save();
        $files->send($copy);

        return $copy;
    }

    private function backups(?BackupStore $store, string $database = '/nowhere/app.db'): BackupFiles
    {
        $folder = new BackupFolder($this->folder);

        return new BackupFiles(new SqliteBackup($database), $folder, new MovingClock(), $store);
    }
}

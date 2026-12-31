<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use Orbel\Console\BackupCommand;
use Orbel\Console\DailyBackup;
use Orbel\Files\Filesystem\S3BackupStore;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Persistence\Backup\BackupAges;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Backup\BackupFolder;
use Orbel\Persistence\Backup\BackupStore;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Files\Filesystem\Buckets;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\Backup\MemoryBackupStore;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BackupCommandTest extends TestCase
{
    public function testSaysInTheLogsAndToThePersonThatTheCopyIsMade(): void
    {
        $folder = sys_get_temp_dir() . '/copies_' . bin2hex(random_bytes(6));
        $logs = Reader::ofTheLogs();
        $said = [];

        self::backup($folder)->run([], static function (string $line) use (&$said): void {
            $said[] = $line;
        });

        $copy = "{$folder}/app-20261229-100000.db";
        self::assertSame(["{$copy} is written and checked. Keep it on another machine (G9)."], $said);
        self::assertSame(['backup.done'], array_column($logs->lines(), 'event.name'));
    }

    public function testSaysThatTheCopyIsAlsoOnS3(): void
    {
        Reader::ofTheLogs();
        $folder = sys_get_temp_dir() . '/copies_' . bin2hex(random_bytes(6));
        $said = [];

        self::backup($folder, new MemoryBackupStore())->run([], static function (string $line) use (&$said): void {
            $said[] = $line;
        });

        self::assertSame(["{$folder}/app-20261229-100000.db is written, checked and sent to S3 (G5)."], $said);
    }

    public function testSaysInTheLogsThatTheSecondCopyOfTheSameSecondFailed(): void
    {
        $command = self::backup(sys_get_temp_dir() . '/copies_' . bin2hex(random_bytes(6)));
        $logs = Reader::ofTheLogs();
        $command->run([], static function (): void {});

        try {
            $command->run([], static function (): void {});
            self::fail('Nothing is refused.');
        } catch (RuntimeException $refusal) {
            $line = $logs->lines()[1] ?? [];
            self::assertSame(['error', 'backup.failed', $refusal->getMessage()], [
                $line['level'] ?? null,
                $line['event.name'] ?? null,
                $line['exception.message'] ?? null,
            ]);
        }
    }

    public function testErasesTheOldCopiesOnceTheNewOneIsMade(): void
    {
        Reader::ofTheLogs();
        $folder = self::folderWith(['app-20261129-095959.db']);

        self::backup($folder)->run([], static function (): void {});

        self::assertSame(["{$folder}/app-20261229-100000.db"], glob("{$folder}/*"));
    }

    public function testKeepsTheOldCopiesWhenTheNewOneFails(): void
    {
        Reader::ofTheLogs();
        $folder = self::folderWith(['app-20261129-095959.db', 'app-20261229-100000.db']);

        try {
            self::backup($folder)->run([], static function (): void {});
            self::fail('Nothing is refused.');
        } catch (RuntimeException) {
            self::assertFileExists("{$folder}/app-20261129-095959.db");
        }
    }

    /**
     * @param list<string> $copies
     * @param list<string> $sent
     */
    #[TestWith([[], ['app-20261229-100000.db']], 'the one of today')]
    #[TestWith([['app-20261229-090000.db'], ['app-20261229-090000.db']], 'the one that S3 refused an hour ago')]
    #[TestWith([['app-20261229-090000.db', 'b.db'], ['app-20261229-090000.db']], 'never the file of a person')]
    public function testSendsEachDay(array $copies, array $sent): void
    {
        $logs = Reader::ofTheLogs();
        [$store, $signals] = [new MemoryBackupStore(), new WorkerSignals()];

        self::backup(self::folderWith($copies), $store, $signals)->run(['--daily'], $signals->stop(...));

        self::assertSame($sent, $store->names());
        self::assertSame(['backup.done'], array_column($logs->lines(), 'event.name'));
    }

    public function testSaysNothingWhenTheLastCopyIsAlreadyThere(): void
    {
        $logs = Reader::ofTheLogs();
        $signals = new WorkerSignals();
        $store = self::createStub(BackupStore::class);
        $store->method('names')->willReturnCallback(static function () use ($signals): array {
            $signals->stop();

            return ['app-20261229-090000.db'];
        });
        $folder = self::folderWith(['app-20261229-090000.db']);

        self::backup($folder, $store, $signals)->run(['--daily'], static fn(): never => self::fail('It says it.'));

        self::assertSame([], $logs->lines());
    }

    public function testErasesTheOldCopiesAlsoWhenTheNewOneIsNotSent(): void
    {
        Reader::ofTheLogs();
        $folder = self::folderWith(['app-20261129-095959.db']);

        try {
            self::backup($folder, new S3BackupStore(Buckets::at(Service::closed())))->run([], static fn() => null);
            self::fail('Nobody listens there.');
        } catch (RuntimeException) {
            self::assertSame(["{$folder}/app-20261229-100000.db"], glob("{$folder}/*"));
        }
    }

    public function testSendsTheCopyEvenWhenAnOldOneCannotBeErased(): void
    {
        $logs = Reader::ofTheLogs();
        $folder = self::folderWith([]);
        mkdir("{$folder}/app-20261129-095959.db");
        $store = new MemoryBackupStore();
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            self::backup($folder, $store)->run([], static function (): void {});
            self::fail('Nothing says it.');
        } catch (RuntimeException $refusal) {
            self::assertStringContainsString('cannot be erased', $refusal->getMessage());
            self::assertSame(['app-20261229-100000.db'], $store->names());
            self::assertSame(['backup.failed'], array_column($logs->lines(), 'event.name'));
        } finally {
            restore_error_handler();
        }
    }

    public function testRefusesAWordThatItDoesNotKnow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Write backup alone');

        self::backup('/nowhere')->run(['/mnt/other'], static function (): void {});
    }

    /** @param list<string> $copies */
    private static function folderWith(array $copies): string
    {
        $folder = sys_get_temp_dir() . '/copies_' . bin2hex(random_bytes(6));
        mkdir($folder);
        array_map(static fn(string $copy): bool => touch("{$folder}/{$copy}"), $copies);

        return $folder;
    }

    private static function backup(
        string $folder,
        ?BackupStore $store = null,
        WorkerSignals $signals = new WorkerSignals(),
    ): BackupCommand {
        $backup = TestDatabase::withCrates('sqlite:')->connection->engine->backup();

        [$copies, $clock] = [new BackupFolder($folder), new MovingClock()];
        $ages = new BackupAges($copies, $backup, $clock);

        return new BackupCommand(
            new BackupFiles($backup, $copies, $clock, $store),
            $ages,
            30,
            new DailyBackup($ages, $signals),
        );
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use Orbel\Console\BackupCommand;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Backup\BackupFolder;
use Orbel\Persistence\Backup\BackupStore;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\Backup\MemoryBackupStore;
use Orbel\Tests\Persistence\TestDatabase;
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

    public function testRefusesAWordThatItDoesNotKnow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Write backup alone');

        self::backup('/nowhere')->run(['/mnt/other'], static function (): void {});
    }

    private static function backup(string $folder, ?BackupStore $store = null): BackupCommand
    {
        $backup = TestDatabase::withCrates('sqlite:')->connection->engine->backup();

        return new BackupCommand(new BackupFiles($backup, new BackupFolder($folder), new MovingClock(), $store));
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Closure;
use Orbel\Console\DailyBackup;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Persistence\Backup\BackupAges;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Backup\BackupFolder;
use Orbel\Tests\Persistence\Backup\WrittenBackup;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DailyBackupTest extends TestCase
{
    public function testMakesACopyAtOnceThenOneEach24Hours(): void
    {
        $files = null;

        $times = self::timesOf(3, static function (BackupFiles $made) use (&$files): void {
            $files = $made;
            $made->save();
        });

        self::assertSame(['29 10h', '30 10h', '31 10h'], $times);
        self::assertCount(3, $files?->names() ?? []);
    }

    public function testWaitsBeforeItTriesAgainWhenTheCopyIsMadeButNotSent(): void
    {
        $tries = [];

        self::timesOf(2, static function (BackupFiles $files) use (&$tries): void {
            $tries[] = hrtime(true);

            if (count($tries) === 1) {
                $files->save();

                throw new RuntimeException('S3 is down.');
            }
        });

        self::assertGreaterThan(200_000_000, ($tries[1] ?? 0) - ($tries[0] ?? 0));
    }

    public function testStopsAtOnceAfterAFailure(): void
    {
        $times = self::timesOf(1, static fn(): never => throw new RuntimeException('The database is down.'));

        self::assertSame(['29 10h'], $times);
    }

    /**
     * @param Closure(BackupFiles): void $copy
     * @return list<string> the day and the hour of each try, until this number of them
     */
    private static function timesOf(int $tries, Closure $copy): array
    {
        $backup = new WrittenBackup(static fn(): bool => true);
        $folder = new BackupFolder(sys_get_temp_dir() . '/copies_' . bin2hex(random_bytes(6)));
        [$clock, $signals, $times] = [new HastyClock(), new WorkerSignals(), []];
        $files = new BackupFiles($backup, $folder, $clock);
        $daily = new DailyBackup(new BackupAges($folder, $backup, $clock), $signals, 100, 2_000);

        $daily->run(static function () use ($clock, $copy, $files, $signals, $tries, &$times): void {
            $times[] = $clock->now()->format('d H\h');

            if (count($times) === $tries) {
                $signals->stop();
            }

            $copy($files);
        });

        return $times;
    }
}

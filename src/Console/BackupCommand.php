<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Orbel\Observability\Log;
use Orbel\Observability\Logging\ExceptionFields;
use Orbel\Observability\Logging\Level;
use Orbel\Observability\Logging\LogRecord;
use Orbel\Persistence\Backup\BackupAges;
use Orbel\Persistence\Backup\BackupFiles;
use Override;
use Throwable;

/** @internal */
final readonly class BackupCommand implements Command
{
    /** @param int $days how long this server keeps a copy */
    public function __construct(
        private BackupFiles $files,
        private BackupAges $ages,
        private int $days,
        private DailyBackup $daily,
    ) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        match ($words) {
            [] => self::noting(fn() => $this->copy($say)),
            ['--daily'] => $this->daily->run(fn() => self::noting(fn() => $this->catchUp($say))),
            default => throw new InvalidArgumentException(
                'Write backup alone, for a copy in the folder backups, or backup --daily, for one each day (G11).',
            ),
        };
    }

    /** @param Closure(): void $work */
    private static function noting(Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $error) {
            Log::write(new LogRecord(Level::Error, 'backup.failed', 'The backup failed', ExceptionFields::of($error)));

            throw $error;
        }
    }

    /** @param Closure(string): void $say */
    private function catchUp(Closure $say): void
    {
        if ($this->ages->isBackupDue()) {
            $this->copy($say);

            return;
        }

        $last = $this->ages->lastCopy();

        if (!$this->files->sendWhenMissing($last)) {
            return;
        }

        Log::info('backup.done', 'The last copy of the database is now on S3');
        $say("The last copy, {$last}, is sent to S3 (G5).");
    }

    /** @param Closure(string): void $say */
    private function copy(Closure $say): void
    {
        $copy = $this->files->save();

        try {
            $this->files->send($copy);
        } finally {
            $this->ages->eraseOlderThan($this->days);
        }

        Log::info('backup.done', 'The database is copied, and the copy is checked');
        $say($this->files->sendsCopies()
            ? "{$copy} is written, checked and sent to S3 (G5)."
            : "{$copy} is written and checked. Keep it on another machine (G9).");
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Orbel\Observability\ExceptionFields;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\LogRecord;
use Orbel\Persistence\Backup\BackupFiles;
use Override;
use Throwable;

/** @internal */
final readonly class BackupCommand implements Command
{
    public function __construct(private BackupFiles $files) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        if ($words !== []) {
            throw new InvalidArgumentException('Write backup alone: the copy goes in the folder backups (G5).');
        }

        try {
            $copy = $this->files->save();
        } catch (Throwable $error) {
            Log::write(new LogRecord(Level::Error, 'backup.failed', 'The backup failed', ExceptionFields::of($error)));

            throw $error;
        }

        Log::info('backup.done', 'The database is copied, and the copy is checked');
        $say($this->files->sendsCopies()
            ? "{$copy} is written, checked and sent to S3 (G5)."
            : "{$copy} is written and checked. Keep it on another machine (G9).");
    }
}

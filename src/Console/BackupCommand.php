<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Orbel\Persistence\Backup\BackupFiles;
use Override;

/** @internal */
final readonly class BackupCommand implements Command
{
    public function __construct(private BackupFiles $files) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $folder = $words[0] ?? '';

        if ($folder === '') {
            throw new InvalidArgumentException('Say in which folder, such as: backup backups (G5).');
        }

        $say("{$this->files->save($folder)} is written and checked. Keep it on another machine (G9).");
    }
}

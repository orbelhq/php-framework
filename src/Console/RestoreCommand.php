<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Persistence\Backup\BackupFiles;
use Override;

/** @internal */
final readonly class RestoreCommand implements Command
{
    public function __construct(private BackupFiles $files) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $this->files->restore($words[0] ?? '');
        $say('The database is back. Start the word migrate next.');
    }
}

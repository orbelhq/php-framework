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
        if ($words === []) {
            $this->showCopies($say);

            return;
        }

        $this->files->restore($words[0]);
        $say('The database is back. Start the word migrate next.');
    }

    /** @param Closure(string): void $say */
    private function showCopies(Closure $say): void
    {
        $names = $this->files->names();

        if ($names === []) {
            $say('There is no copy yet. The word backup makes one (G5).');

            return;
        }

        array_walk($names, static fn(string $name) => $say($name));
        $say('Say which one, such as: restore ' . $names[0] . ' (G6).');
    }
}

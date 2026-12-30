<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** @internal */
final readonly class BackupFiles
{
    public function __construct(private Backup $backup, private string $folder, private ClockInterface $clock) {}

    /** @return string the file of the copy */
    public function save(): string
    {
        // A copy holds everything that the database knows about people.
        $before = umask(0o077);

        try {
            return $this->copy();
        } finally {
            umask($before);
        }
    }

    /** @return list<string> the copies of this kind of database, the last one first */
    public function names(): array
    {
        $files = is_dir($this->folder) ? scandir($this->folder, SCANDIR_SORT_DESCENDING) : [];
        $isCopy = fn(string $name): bool => str_ends_with($name, ".{$this->backup->extension()}");

        return array_values(array_filter($files === false ? [] : $files, $isCopy));
    }

    public function restore(string $name): void
    {
        if (!in_array($name, $this->names(), true)) {
            throw new InvalidArgumentException(
                "{$this->folder} has no copy \"{$name}\". The word restore alone shows those that it has (G6).",
            );
        }

        $copy = "{$this->folder}/{$name}";
        $this->backup->check($copy);
        $this->backup->restore($copy);
    }

    private function copy(): string
    {
        $copy = "{$this->folder}/app-{$this->clock->now()->format('Ymd-His')}.{$this->backup->extension()}";

        if (!is_dir($this->folder) && !mkdir($this->folder) && !is_dir($this->folder)) {
            throw new RuntimeException("The folder {$this->folder} cannot be created.");
        }

        if (file_exists($copy)) {
            throw new RuntimeException("{$copy} is already there.");
        }

        $this->write($copy);

        return $copy;
    }

    /** A copy appears whole or not at all. */
    private function write(string $copy): void
    {
        // Two programs can copy the database in the same second.
        $part = "{$copy}." . bin2hex(random_bytes(4)) . '.part';

        try {
            $this->backup->save($part);
            $this->backup->check($part);

            if (!rename($part, $copy)) {
                throw new RuntimeException("{$copy} cannot be written.");
            }
        } finally {
            if (file_exists($part)) {
                unlink($part);
            }
        }
    }
}

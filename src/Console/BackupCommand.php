<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use Orbel\Persistence\Backup;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** @internal */
final readonly class BackupCommand
{
    public function __construct(private Backup $backup, private ClockInterface $clock) {}

    /** @return string the file of the copy */
    public function save(string $folder): string
    {
        if ($folder === '') {
            throw new InvalidArgumentException('Say in which folder, such as: backup backups (G5).');
        }

        // A copy holds everything that the database knows about people.
        $before = umask(0o077);

        try {
            return $this->copyTo($folder);
        } finally {
            umask($before);
        }
    }

    public function restore(string $copy): void
    {
        if (!is_file($copy)) {
            throw new InvalidArgumentException(
                "\"{$copy}\" is not a file. Say which copy, "
                . "such as: restore backups/app-20270105-090000.{$this->backup->extension()} (G6).",
            );
        }

        $this->backup->check($copy);
        $this->backup->restore($copy);
    }

    private function copyTo(string $folder): string
    {
        $copy = "{$folder}/app-{$this->clock->now()->format('Ymd-His')}.{$this->backup->extension()}";

        if (!is_dir($folder) && !mkdir($folder, recursive: true)) {
            throw new RuntimeException("The folder {$folder} cannot be created.");
        }

        if (file_exists($copy)) {
            throw new RuntimeException("{$copy} is already there.");
        }

        $this->backup->save($copy);
        $this->backup->check($copy);

        return $copy;
    }
}

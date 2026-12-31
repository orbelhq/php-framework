<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use Closure;
use RuntimeException;

/**
 * The copies that are on this server.
 *
 * @internal
 */
final readonly class BackupFolder
{
    public function __construct(public string $path) {}

    /** @return list<string> */
    public function names(): array
    {
        $names = is_dir($this->path) ? scandir($this->path) : [];

        return $names === false ? [] : $names;
    }

    public function has(string $name): bool
    {
        return is_file($this->file($name));
    }

    public function file(string $name): string
    {
        return "{$this->path}/{$name}";
    }

    public function remove(string $name): void
    {
        $file = $this->file($name);
        clearstatcache(true, $file);

        if (file_exists($file) && !unlink($file)) {
            throw new RuntimeException("{$file} is too old, and cannot be erased (G11).");
        }
    }

    /**
     * @param Closure(string): mixed $write writes this file, and checks it
     * @return string the file of the copy
     */
    public function add(string $name, Closure $write): string
    {
        // A copy holds everything that the database knows about people.
        $before = umask(0o077);

        try {
            $this->create();
            $this->addWhole($this->file($name), $write);

            return $this->file($name);
        } finally {
            umask($before);
        }
    }

    private function create(): void
    {
        if (!is_dir($this->path) && !mkdir($this->path) && !is_dir($this->path)) {
            throw new RuntimeException("The folder {$this->path} cannot be created.");
        }
    }

    /**
     * A copy appears whole or not at all.
     *
     * @param Closure(string): mixed $write
     */
    private function addWhole(string $copy, Closure $write): void
    {
        if (file_exists($copy)) {
            throw new RuntimeException("{$copy} is already there.");
        }

        // Two programs can copy the database in the same second.
        $part = "{$copy}." . bin2hex(random_bytes(4)) . '.part';

        try {
            $write($part);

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

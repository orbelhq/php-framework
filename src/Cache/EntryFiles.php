<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Generator;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;

/**
 * The entry files of a cache folder: one per key, named by the SHA-256 of the key, written and deleted under the
 * lock of their key ({@see Locks}).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class EntryFiles
{
    private Locks $locks;

    public function __construct(private string $directory)
    {
        $this->locks = new Locks($directory);
    }

    /**
     * Adds one to the integer stored under the key (0 when there is none) and stores it for `$seconds`, under a
     * lock shared by every worker of the machine: concurrent calls never read the same count.
     *
     * @throws FilesystemException when the lock cannot be taken, or the count cannot be read or stored
     */
    public function increment(string $key, int $seconds): int
    {
        $file = $this->file($key);

        return $this->locks->hold($file, function () use ($file, $key, $seconds): int {
            $count = $this->decode($file, Files::read($file) ?? '')?->stored->value;
            $count = (is_int($count) ? $count : 0) + 1;
            $this->write($file, Entry::lasting($key, $count, $seconds));

            return $count;
        });
    }

    /**
     * Deletes the entry of the key, and tells whether it was live: of the calls made at once, one alone gets true.
     *
     * @throws FilesystemException when it cannot be read or deleted, or its lock cannot be taken
     */
    public function take(string $key): bool
    {
        $file = $this->file($key);

        return $this->locks->hold($file, function () use ($file): bool {
            $isLive = $this->decode($file, Files::read($file) ?? '') !== null;
            Files::remove($file);

            return $isLive;
        });
    }

    /**
     * Writes the entry under the lock of its file: a reader that found the file dead never deletes it meanwhile.
     *
     * @throws FilesystemException when it cannot be written
     */
    public function store(Entry $entry): void
    {
        $file = $this->file($entry->key);
        $this->locks->hold($file, fn() => $this->write($file, $entry));
    }

    /**
     * @throws FilesystemException when it cannot be written
     */
    private function write(string $file, Entry $entry): void
    {
        Files::replace($file, $entry->encode(), Files::PRIVATE_FILE);
    }

    /**
     * The live entry of a cache file; a damaged or expired entry, or one of another key, is deleted and read as
     * null. It is read again under the lock of the file before the delete: another worker may have just stored it.
     *
     * @throws FilesystemException when the entry cannot be read or deleted, or its lock cannot be taken
     */
    public function live(string $file): ?Entry
    {
        $contents = Files::read($file);

        if ($contents === null) {
            return null;
        }

        return $this->decode($file, $contents) ?? $this->locks->hold($file, fn(): ?Entry => $this->discard($file));
    }

    /**
     * The live entry of the file, read again; deleted when it is dead still.
     *
     * @throws FilesystemException when the entry cannot be read or deleted, or its lock cannot be taken
     */
    private function discard(string $file): ?Entry
    {
        $entry = $this->decode($file, Files::read($file) ?? '');

        if ($entry === null) {
            Files::remove($file);
        }

        return $entry;
    }

    /**
     * The entry of the contents when it is live and of the key of the file; null otherwise. Deletes nothing.
     */
    private function decode(string $file, string $contents): ?Entry
    {
        $entry = Entry::decode($contents);

        return $entry !== null && $this->isLiveIn($entry, $file) ? $entry : null;
    }

    private function isLiveIn(Entry $entry, string $file): bool
    {
        return !$entry->expired() && hash_equals($this->file($entry->key), $file);
    }

    /**
     * Runs the operation on each file of an entry, even after one fails, and stops at each file: the caller goes on
     * when it wants.
     *
     * @param Closure(string): mixed $operation
     *
     * @return Generator<int, null, void, bool> false when the operation failed on a file
     *
     * @throws FilesystemException when the folder cannot be listed
     */
    public function sweep(Closure $operation): Generator
    {
        $isDone = true;

        foreach (Folders::each($this->directory) as $file) {
            $isDone = (!str_ends_with($file, '.cache') || self::attempt($operation, $file)) && $isDone;

            yield;
        }

        return $isDone;
    }

    /**
     * @param Closure(string): mixed $operation
     *
     * @return bool false when the operation failed on the file
     */
    private static function attempt(Closure $operation, string $file): bool
    {
        try {
            $operation($file);
        } catch (FilesystemException) {
            return false;
        }

        return true;
    }

    public function file(string $key): string
    {
        if ($key === '' || strpbrk($key, '{}()/\@:') !== false) {
            throw new InvalidKeyException(sprintf('Invalid cache key "%s".', $key));
        }

        return sprintf('%s/%s.cache', $this->directory, hash('sha256', $key));
    }
}

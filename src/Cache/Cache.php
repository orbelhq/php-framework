<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use DateInterval;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * PSR-16 cache stored in files, one per key, under `storage/cache`. Shared by every worker. Expired entries are
 * deleted when read, and by `prune()` (`orbel cache:prune`). The folder is created `0700` and each file `0600`:
 * sessions live here. A write, a count and the delete of a dead entry take the lock of their key ({@see Locks}):
 * up to 256 `NN.lock` files stay in the folder, also after `clear()`.
 * A file is named by the SHA-256 of its key and holds an {@see Entry} with the key, which a read checks.
 *
 * Values are stored with `serialize()`: PSR-16 caches any serializable value, objects included, so `unserialize()`
 * cannot refuse classes. The folder is trusted, like the rest of `storage/`.
 */
final readonly class Cache implements CacheInterface, Counter
{
    private Locks $locks;

    public function __construct(private string $directory)
    {
        $this->locks = new Locks($directory);
    }

    /**
     * @throws CacheException when the entry exists and cannot be read or deleted, or its lock cannot be taken
     */
    #[Override]
    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->entry($key);

        return $entry === null ? $default : $entry->value;
    }

    #[Override]
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $entry = Entry::lasting($key, $value, $ttl);

        if ($entry->expired()) {
            return $this->delete($key);
        }

        try {
            $this->store($entry);
        } catch (FilesystemException) {
            return false;
        }

        return true;
    }

    /**
     * Adds one to the integer stored under the key (0 when there is none) and stores it for `$seconds`, under a
     * lock shared by every worker of the machine: concurrent calls never read the same count.
     *
     * @throws FilesystemException when the lock cannot be taken, or the count cannot be read or stored
     */
    #[Override]
    public function increment(string $key, int $seconds): int
    {
        $file = $this->file($key);

        return $this->locks->hold($file, function () use ($file, $key, $seconds): int {
            $count = $this->decode($file, Files::read($file) ?? '')?->value;
            $count = (is_int($count) ? $count : 0) + 1;
            $this->write($file, Entry::lasting($key, $count, $seconds));

            return $count;
        });
    }

    /**
     * Returns the cached value, or computes it with `$compute`, stores it and returns it.
     * A value read back from the cache is `mixed`, as the file holds any value: check its type before using it.
     *
     * @param Closure(): mixed $compute
     *
     * @throws CacheException when the entry exists and cannot be read or deleted, or its lock cannot be taken
     */
    public function remember(string $key, int|DateInterval|null $ttl, Closure $compute): mixed
    {
        $entry = $this->entry($key);

        if ($entry !== null) {
            return $entry->value;
        }

        $value = $compute();
        $this->set($key, $value, $ttl);

        return $value;
    }

    #[Override]
    public function delete(string $key): bool
    {
        try {
            Files::remove($this->file($key));
        } catch (FilesystemException) {
            return false;
        }

        return true;
    }

    /**
     * Deletes the expired and damaged entries: a key that is never read again would otherwise stay on disk.
     * `orbel cache:prune` runs it, out of the requests: it reads every file of the cache.
     *
     * @return bool false when an entry could not be read or deleted: it is left for the next prune
     *
     * @throws FilesystemException when the folder cannot be listed
     */
    public function prune(): bool
    {
        return $this->sweep(fn(string $file): ?Entry => $this->live($file));
    }

    #[Override]
    public function clear(): bool
    {
        return $this->sweep(Files::remove(...));
    }

    /**
     * @param iterable<string> $keys
     *
     * @return array<string, mixed>
     *
     * @throws CacheException when an entry exists and cannot be read or deleted, or its lock cannot be taken
     */
    #[Override]
    public function getMultiple(iterable $keys, mixed $default = null): array
    {
        $values = [];

        foreach ($keys as $key) {
            $values[$key] = $this->get($key, $default);
        }

        return $values;
    }

    /**
     * @param iterable<mixed, mixed> $values keys are the cache keys
     */
    #[Override]
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        $stored = true;

        foreach ($values as $key => $value) {
            $stored = (is_string($key) || is_int($key)) && $this->set((string) $key, $value, $ttl) && $stored;
        }

        return $stored;
    }

    /**
     * @param iterable<string> $keys
     */
    #[Override]
    public function deleteMultiple(iterable $keys): bool
    {
        $deleted = true;

        foreach ($keys as $key) {
            $deleted = $this->delete($key) && $deleted;
        }

        return $deleted;
    }

    /**
     * @throws CacheException when the entry exists and cannot be read or deleted, or its lock cannot be taken
     */
    #[Override]
    public function has(string $key): bool
    {
        return $this->entry($key) !== null;
    }

    /**
     * Writes the entry under the lock of its file: a reader that found the file dead never deletes it meanwhile.
     *
     * @throws FilesystemException when it cannot be written
     */
    private function store(Entry $entry): void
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
     * The live entry of the key.
     *
     * @throws CacheException when it exists and cannot be read or deleted, or its lock cannot be taken
     */
    private function entry(string $key): ?Entry
    {
        try {
            return $this->live($this->file($key));
        } catch (FilesystemException $error) {
            throw new CacheException($error->getMessage(), previous: $error);
        }
    }

    /**
     * The live entry of a cache file; a damaged or expired entry, or one of another key, is deleted and read as
     * null. It is read again under the lock of the file before the delete: another worker may have just stored it.
     *
     * @throws FilesystemException when the entry cannot be read or deleted, or its lock cannot be taken
     */
    private function live(string $file): ?Entry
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

        return $entry !== null && !$entry->expired() && hash_equals($this->file($entry->key), $file) ? $entry : null;
    }

    /**
     * Runs the operation on each file of an entry, even after one fails.
     *
     * @param Closure(string): mixed $operation
     *
     * @return bool false when the operation failed on a file
     */
    private function sweep(Closure $operation): bool
    {
        $swept = true;

        foreach (Files::matching($this->directory . '/*.cache') as $file) {
            try {
                $operation($file);
            } catch (FilesystemException) {
                $swept = false;
            }
        }

        return $swept;
    }

    private function file(string $key): string
    {
        if ($key === '' || strpbrk($key, '{}()/\@:') !== false) {
            throw new InvalidKeyException(sprintf('Invalid cache key "%s".', $key));
        }

        return sprintf('%s/%s.cache', $this->directory, hash('sha256', $key));
    }
}

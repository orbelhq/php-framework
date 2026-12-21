<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use DateInterval;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Filesystem\OpenFile;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * PSR-16 cache stored in files, one per key, under `storage/cache`. Shared by every worker. Expired entries are
 * deleted when read, and by `prune()`. The folder is created `0700` and each file `0600`: sessions live here.
 * A file is named by the SHA-256 of its key and holds an {@see Entry} with the key, which a read checks.
 *
 * Values are stored with `serialize()`: PSR-16 caches any serializable value, objects included, so `unserialize()`
 * cannot refuse classes. The folder is trusted, like the rest of `storage/`.
 */
final readonly class Cache implements CacheInterface, Counter
{
    /** The hexadecimal digits of the SHA-256 of a key that name its lock: 256 lock files. */
    private const int LOCK_NAME_LENGTH = 2;

    public function __construct(private string $directory) {}

    /**
     * @throws CacheException when the entry exists and cannot be read or deleted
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
     * @throws CacheException when the count cannot be read
     * @throws FilesystemException when the lock cannot be taken or the count cannot be stored
     */
    #[Override]
    public function increment(string $key, int $seconds): int
    {
        $lock = $this->lock($key);

        try {
            $count = $this->get($key, 0);
            $count = (is_int($count) ? $count : 0) + 1;

            $this->store(Entry::lasting($key, $count, $seconds));

            return $count;
        } finally {
            $lock->close();
        }
    }

    /**
     * Returns the cached value, or computes it with `$compute`, stores it and returns it.
     * A value read back from the cache is `mixed`, as the file holds any value: check its type before using it.
     *
     * @param Closure(): mixed $compute
     *
     * @throws CacheException when the entry exists and cannot be read or deleted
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
     * Deletes the expired and damaged entries: a key that is never read again would otherwise stay on disk. The
     * cache runs it on one write in a hundred, like the garbage collection of PHP sessions.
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
     * @throws CacheException when an entry exists and cannot be read or deleted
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
     * @throws CacheException when the entry exists and cannot be read or deleted
     */
    #[Override]
    public function has(string $key): bool
    {
        return $this->entry($key) !== null;
    }

    /**
     * @throws FilesystemException when it cannot be written
     */
    private function store(Entry $entry): void
    {
        Folders::create($this->directory, Folders::PRIVATE_FOLDER);
        Files::replace($this->file($entry->key), $entry->encode(), Files::PRIVATE_FILE);

        if (random_int(1, 100) === 1) {
            $this->prune();
        }
    }

    /**
     * The live entry of the key.
     *
     * @throws CacheException when it exists and cannot be read or deleted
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
     * null.
     *
     * @throws FilesystemException when the entry cannot be read or deleted
     */
    private function live(string $file): ?Entry
    {
        $contents = Files::read($file);

        if ($contents === null) {
            return null;
        }

        $entry = Entry::decode($contents);

        if ($entry !== null && !$entry->expired() && hash_equals($this->file($entry->key), $file)) {
            return $entry;
        }

        Files::remove($file);

        return null;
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

    /**
     * Takes one of the lock files, chosen by the key: two keys rarely wait for each other.
     *
     * @throws FilesystemException when it cannot be taken
     */
    private function lock(string $key): OpenFile
    {
        Folders::create($this->directory, Folders::PRIVATE_FOLDER);
        $name = substr(hash('sha256', $key), 0, self::LOCK_NAME_LENGTH);
        $lock = Files::open(sprintf('%s/%s.lock', $this->directory, $name), Files::PRIVATE_FILE);
        $lock->lock(LOCK_EX);

        return $lock;
    }
}

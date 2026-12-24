<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use DateInterval;
use Generator;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * PSR-16 cache stored in files, one per key, under `storage/cache`. Shared by every worker. Expired entries are
 * deleted when read, and by `prune()`, which a worker runs. The folder is created `0700` and each file `0600`:
 * sessions live here. A write, a count and the delete of a dead entry take the lock of their key ({@see Locks}):
 * up to 256 `NN.lock` files stay in the folder, also after `clear()`.
 * A file is named by the SHA-256 of its key and holds an {@see Entry} with the key, which a read checks.
 *
 * Values are stored with `serialize()`: PSR-16 caches any serializable value, objects included, so `unserialize()`
 * cannot refuse classes. The folder is trusted, like the rest of `storage/`.
 */
final readonly class Cache implements CacheInterface, Counter
{
    private EntryFiles $files;

    public function __construct(string $directory)
    {
        $this->files = new EntryFiles($directory);
    }

    /**
     * @throws CacheException when the entry exists and cannot be read or deleted, or its lock cannot be taken
     */
    #[Override]
    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->entry($key);

        return $entry === null ? $default : $entry->stored->value;
    }

    #[Override]
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $entry = Entry::lasting($key, $value, $ttl);

        if ($entry->expired()) {
            return $this->delete($key);
        }

        try {
            $this->files->store($entry);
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
        return $this->files->increment($key, $seconds);
    }

    /**
     * Returns the cached value, or computes it with `$compute`, stores it and returns it.
     * The value read back has the type that `$compute` gives: use another key when that type changes.
     *
     * @template T
     *
     * @param Closure(): T $compute
     *
     * @return T
     *
     * @throws CacheException when the entry exists and cannot be read or deleted, or its lock cannot be taken
     */
    public function remember(string $key, int|DateInterval|null $ttl, Closure $compute): mixed
    {
        $entry = $this->entry($key);

        if ($entry !== null) {
            /** @var T $stored the same key keeps the same type */
            $stored = $entry->stored->value;

            return $stored;
        }

        $value = $compute();
        $this->set($key, $value, $ttl);

        return $value;
    }

    #[Override]
    public function delete(string $key): bool
    {
        try {
            Files::remove($this->files->file($key));
        } catch (FilesystemException) {
            return false;
        }

        return true;
    }

    /**
     * Deletes the entry of the key, and tells whether it was there: of the calls made at once, one alone gets true.
     *
     * @throws FilesystemException when it cannot be read or deleted, or its lock cannot be taken
     */
    public function take(string $key): bool
    {
        return $this->files->take($key);
    }

    /**
     * Deletes the expired and damaged entries: a key that is never read again would otherwise stay on disk.
     * A worker runs it, out of the requests: it reads every file of the cache.
     *
     * @return bool false when an entry could not be read or deleted: it is left for the next prune
     *
     * @throws FilesystemException when the folder cannot be listed
     */
    public function prune(): bool
    {
        return self::finish($this->pruning());
    }

    /**
     * The same, which stops at each file.
     *
     * @internal A worker prunes with it between two requests: it may change in a minor release.
     *
     * @return Generator<int, null, void, bool>
     *
     * @throws FilesystemException when the folder cannot be listed
     */
    public function pruning(): Generator
    {
        return $this->files->sweep($this->files->live(...));
    }

    #[Override]
    public function clear(): bool
    {
        return self::finish($this->files->sweep(Files::remove(...)));
    }

    /**
     * @param Generator<int, null, void, bool> $sweep
     */
    private static function finish(Generator $sweep): bool
    {
        while ($sweep->valid()) {
            $sweep->next();
        }

        return $sweep->getReturn();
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
            $stored = $this->setValid($key, $value, $ttl) && $stored;
        }

        return $stored;
    }

    /**
     * Stores the value when its key is a string or an integer; false otherwise.
     */
    private function setValid(mixed $key, mixed $value, int|DateInterval|null $ttl): bool
    {
        return (is_string($key) || is_int($key)) && $this->set((string) $key, $value, $ttl);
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
     * The live entry of the key.
     *
     * @throws CacheException when it exists and cannot be read or deleted, or its lock cannot be taken
     */
    private function entry(string $key): ?Entry
    {
        try {
            return $this->files->live($this->files->file($key));
        } catch (FilesystemException $error) {
            throw new CacheException($error->getMessage(), previous: $error);
        }
    }
}

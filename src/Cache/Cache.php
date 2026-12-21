<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Override;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/**
 * PSR-16 cache stored in files, one per key, under `storage/cache`. Shared by every worker. Expired entries are
 * deleted when read, and by `prune()`. The folder is created `0700` and each file `0600`: sessions live here.
 * A file is named by the SHA-256 of its key and holds the key, which a read checks.
 *
 * Values are stored with `serialize()`: PSR-16 caches any serializable value, objects included, so `unserialize()`
 * cannot refuse classes. The folder is trusted, like the rest of `storage/`.
 */
final readonly class Cache implements CacheInterface, Counter
{
    public function __construct(private string $directory) {}

    #[Override]
    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->read($key);

        return $entry === null ? $default : $entry[1];
    }

    #[Override]
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $seconds = self::seconds($ttl);

        if ($seconds !== null && $seconds <= 0) {
            return $this->delete($key);
        }

        $file = $this->file($key);

        if (!$this->makeDirectory()) {
            return false;
        }

        $temporary = $file . '.' . bin2hex(random_bytes(4));
        $expires = $seconds === null ? 0 : time() + $seconds;

        if (random_int(1, 100) === 1) {
            $this->prune();
        }

        $written = @touch($temporary) && chmod($temporary, 0o600)
            && file_put_contents($temporary, serialize([$expires, $value, $key])) !== false;

        if ($written && @rename($temporary, $file)) {
            return true;
        }

        @unlink($temporary);

        return false;
    }

    /**
     * Adds one to the integer stored under the key (0 when there is none) and stores it for `$seconds`, under a
     * lock shared by every worker of the machine: concurrent calls never read the same count.
     *
     * @throws RuntimeException when the lock cannot be taken or the count cannot be stored
     */
    #[Override]
    public function increment(string $key, int $seconds): int
    {
        $lock = $this->lock($key);

        try {
            $count = $this->get($key, 0);
            $count = (is_int($count) ? $count : 0) + 1;

            if (!$this->set($key, $count, $seconds)) {
                throw new RuntimeException(sprintf('The cache cannot store "%s".', $key));
            }

            return $count;
        } finally {
            fclose($lock);
        }
    }

    /**
     * Returns the cached value, or computes it with `$compute`, stores it and returns it.
     *
     * @template T
     *
     * @param Closure(): T $compute
     *
     * @return T
     */
    public function remember(string $key, int|DateInterval|null $ttl, Closure $compute): mixed
    {
        $entry = $this->read($key);

        if ($entry !== null) {
            /** @var T */
            return $entry[1];
        }

        $value = $compute();
        $this->set($key, $value, $ttl);

        return $value;
    }

    #[Override]
    public function delete(string $key): bool
    {
        $file = $this->file($key);

        return !is_file($file) || unlink($file);
    }

    /**
     * Deletes the expired and damaged entries: a key that is never read again would otherwise stay on disk. The
     * cache runs it on one write in a hundred, like the garbage collection of PHP sessions.
     */
    public function prune(): void
    {
        foreach ($this->files() as $file) {
            $entry = self::entry($file);

            if ($entry === null || self::expired($entry)) {
                @unlink($file);
            }
        }
    }

    #[Override]
    public function clear(): bool
    {
        foreach ($this->files() as $file) {
            unlink($file);
        }

        return true;
    }

    /**
     * @param iterable<string> $keys
     *
     * @return array<string, mixed>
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

    #[Override]
    public function has(string $key): bool
    {
        return $this->read($key) !== null;
    }

    /**
     * @return array{int, mixed, string}|null the expiry time (0 for never), the value and the key
     */
    private function read(string $key): ?array
    {
        $file = $this->file($key);
        $entry = self::entry($file);

        if ($entry === null || $entry[2] !== $key || self::expired($entry)) {
            @unlink($file);

            return null;
        }

        return $entry;
    }

    /**
     * The entry of a cache file; null when the file is missing, damaged, or written by 1.1 without its key.
     *
     * @return array{int, mixed, string}|null the expiry time, the value and the key
     */
    private static function entry(string $file): ?array
    {
        $contents = is_file($file) ? @file_get_contents($file) : false;
        $entry = $contents === false ? false : @unserialize($contents);

        if (!is_array($entry) || !is_int($entry[0] ?? null) || !array_key_exists(1, $entry)) {
            return null;
        }

        return is_string($entry[2] ?? null) ? [$entry[0], $entry[1], $entry[2]] : null;
    }

    /**
     * @param array{int, mixed, string} $entry
     */
    private static function expired(array $entry): bool
    {
        return $entry[0] !== 0 && $entry[0] <= time();
    }

    private function file(string $key): string
    {
        if ($key === '' || strpbrk($key, '{}()/\@:') !== false) {
            throw new InvalidKeyException(sprintf('Invalid cache key "%s".', $key));
        }

        return sprintf('%s/%s.cache', $this->directory, hash('sha256', $key));
    }

    /**
     * @return list<string> the files of the entries
     */
    private function files(): array
    {
        $files = glob($this->directory . '/*.cache');

        return $files === false ? [] : $files;
    }

    private function makeDirectory(): bool
    {
        return is_dir($this->directory) || @mkdir($this->directory, 0o700, true) || is_dir($this->directory);
    }

    /**
     * Takes one of 256 lock files, chosen by the key: two keys rarely wait for each other.
     *
     * @return resource
     */
    private function lock(string $key)
    {
        $file = sprintf('%s/%s.lock', $this->directory, substr(hash('sha256', $key), 0, 2));
        $lock = $this->makeDirectory() ? @fopen($file, 'c') : false;

        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('The lock of the cache cannot be taken.');
        }

        @chmod($file, 0o600);

        return $lock;
    }

    private static function seconds(int|DateInterval|null $ttl): ?int
    {
        if (!$ttl instanceof DateInterval) {
            return $ttl;
        }

        $now = new DateTimeImmutable();

        return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
    }
}

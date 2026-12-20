<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Psr\SimpleCache\CacheInterface;

/**
 * PSR-16 cache stored in files, one per key, under `storage/cache`. Shared by every worker. Expired entries are
 * deleted when read, and by `prune()`.
 */
final readonly class Cache implements CacheInterface
{
    public function __construct(private string $directory) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->read($key);

        return $entry === null ? $default : $entry[1];
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        $seconds = self::seconds($ttl);

        if ($seconds !== null && $seconds <= 0) {
            return $this->delete($key);
        }

        if (!is_dir($this->directory) && !@mkdir($this->directory, 0o777, true) && !is_dir($this->directory)) {
            return false;
        }

        $file = $this->file($key);
        $temporary = $file . '.' . bin2hex(random_bytes(4));
        $expires = $seconds === null ? 0 : time() + $seconds;

        if (random_int(1, 1000) === 1) {
            $this->prune();
        }

        return file_put_contents($temporary, serialize([$expires, $value])) !== false && rename($temporary, $file);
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
    public function remember(string $key, null|int|DateInterval $ttl, Closure $compute): mixed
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

    public function delete(string $key): bool
    {
        $file = $this->file($key);

        return !is_file($file) || unlink($file);
    }

    /**
     * Deletes the expired and damaged entries: a key that is never read again would otherwise stay on disk. The
     * cache runs it on one write in a thousand, like the garbage collection of PHP sessions.
     */
    public function prune(): void
    {
        $files = glob($this->directory . '/*.cache');

        foreach ($files === false ? [] : $files as $file) {
            $entry = self::entry($file);

            if ($entry === null || self::expired($entry)) {
                @unlink($file);
            }
        }
    }

    public function clear(): bool
    {
        $files = glob($this->directory . '/*.cache');

        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }

        return true;
    }

    /**
     * @param iterable<string> $keys
     *
     * @return array<string, mixed>
     */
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
    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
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
    public function deleteMultiple(iterable $keys): bool
    {
        $deleted = true;

        foreach ($keys as $key) {
            $deleted = $this->delete($key) && $deleted;
        }

        return $deleted;
    }

    public function has(string $key): bool
    {
        return $this->read($key) !== null;
    }

    /**
     * @return array{int, mixed}|null the expiry time (0 for never) and the value
     */
    private function read(string $key): ?array
    {
        $file = $this->file($key);
        $entry = self::entry($file);

        if ($entry === null || self::expired($entry)) {
            @unlink($file);

            return null;
        }

        return $entry;
    }

    /**
     * The entry of a cache file; null when the file is missing or damaged.
     *
     * @return array{int, mixed}|null
     */
    private static function entry(string $file): ?array
    {
        $contents = is_file($file) ? @file_get_contents($file) : false;
        $entry = $contents === false ? false : @unserialize($contents);

        if (!is_array($entry) || !is_int($entry[0] ?? null) || !array_key_exists(1, $entry)) {
            return null;
        }

        return [$entry[0], $entry[1]];
    }

    /**
     * @param array{int, mixed} $entry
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

        return sprintf('%s/%s.cache', $this->directory, hash('xxh128', $key));
    }

    private static function seconds(null|int|DateInterval $ttl): ?int
    {
        if (!$ttl instanceof DateInterval) {
            return $ttl;
        }

        $now = new DateTimeImmutable();

        return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
    }
}

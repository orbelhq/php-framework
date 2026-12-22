<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use DateInterval;
use LogicException;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * A PSR-16 cache in memory that counts its reads, for a test of how often a value is read. Like a full or broken
 * disk, it refuses to store while `$refusesWrites` is true and to delete while `$refusesDeletes` is true.
 */
final class CountingCache implements CacheInterface
{
    public int $reads = 0;

    public bool $refusesWrites = false;

    public bool $refusesDeletes = false;

    /** @var array<string, mixed> */
    private array $values = [];

    /**
     * @return list<string> the keys of the stored values
     */
    public function keys(): array
    {
        return array_keys($this->values);
    }

    #[Override]
    public function get(string $key, mixed $default = null): mixed
    {
        ++$this->reads;

        return $this->values[$key] ?? $default;
    }

    #[Override]
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        if ($this->refusesWrites) {
            return false;
        }

        $this->values[$key] = $value;

        return true;
    }

    #[Override]
    public function delete(string $key): bool
    {
        if ($this->refusesDeletes) {
            return false;
        }

        unset($this->values[$key]);

        return true;
    }

    #[Override]
    public function clear(): bool
    {
        $this->values = $this->refusesDeletes ? $this->values : [];

        return !$this->refusesDeletes;
    }

    #[Override]
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        throw new LogicException('Only get, set, delete, clear and has are supported.');
    }

    /**
     * @param iterable<mixed, mixed> $values
     */
    #[Override]
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        throw new LogicException('Only get, set, delete, clear and has are supported.');
    }

    #[Override]
    public function deleteMultiple(iterable $keys): bool
    {
        throw new LogicException('Only get, set, delete, clear and has are supported.');
    }

    #[Override]
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }
}

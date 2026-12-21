<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use DateInterval;
use LogicException;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * A PSR-16 cache in memory that counts its reads, for a test of how often a value is read.
 */
final class CountingCache implements CacheInterface
{
    public int $reads = 0;

    /** @var array<string, mixed> */
    private array $values = [];

    #[Override]
    public function get(string $key, mixed $default = null): mixed
    {
        ++$this->reads;

        return $this->values[$key] ?? $default;
    }

    #[Override]
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $this->values[$key] = $value;

        return true;
    }

    #[Override]
    public function delete(string $key): bool
    {
        unset($this->values[$key]);

        return true;
    }

    #[Override]
    public function clear(): bool
    {
        throw new LogicException('Only get, set, delete and has are supported.');
    }

    #[Override]
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        throw new LogicException('Only get, set, delete and has are supported.');
    }

    /**
     * @param iterable<mixed, mixed> $values
     */
    #[Override]
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        throw new LogicException('Only get, set, delete and has are supported.');
    }

    #[Override]
    public function deleteMultiple(iterable $keys): bool
    {
        throw new LogicException('Only get, set, delete and has are supported.');
    }

    #[Override]
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }
}

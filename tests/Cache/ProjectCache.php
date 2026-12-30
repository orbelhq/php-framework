<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use DateInterval;
use Override;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/** What a project could write to keep its cache elsewhere. */
final class ProjectCache implements CacheInterface
{
    /** @var array<string, string> */
    private array $texts = [];

    /** @var array<string, int> */
    private array $ends = [];

    public function __construct(private readonly bool $isFull = false, private readonly string $failure = '') {}

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->texts);
    }

    public function lastEnd(): int
    {
        return array_last($this->ends) ?? 0;
    }

    public function onlyName(): string
    {
        return implode(' and ', $this->names());
    }

    #[Override]
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->has($key) ? $this->texts[$key] ?? $default : $default;
    }

    #[Override]
    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        if ($this->isFull || !is_string($value) || !is_int($ttl)) {
            return false;
        }

        [$this->texts[$key], $this->ends[$key]] = [$value, time() + $ttl];

        return true;
    }

    #[Override]
    public function delete(string $key): bool
    {
        unset($this->texts[$key], $this->ends[$key]);

        return !$this->isFull;
    }

    #[Override]
    public function clear(): bool
    {
        [$this->texts, $this->ends] = [[], []];

        return true;
    }

    /** @return array<string, mixed> */
    #[Override]
    public function getMultiple(iterable $keys, mixed $default = null): array
    {
        $found = [];

        foreach ($keys as $key) {
            $found[$key] = $this->get($key, $default);
        }

        return $found;
    }

    /** @param iterable<mixed, mixed> $values */
    #[Override]
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            if (!is_string($key) || !$this->set($key, $value, $ttl)) {
                return false;
            }
        }

        return true;
    }

    #[Override]
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    #[Override]
    public function has(string $key): bool
    {
        return $this->failure === ''
            ? ($this->ends[$key] ?? 0) > time()
            : throw new RuntimeException($this->failure);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Session\SessionStore;
use Override;
use RuntimeException;

/**
 * Sessions in memory, whose keys, lifetimes and reads a test sees. Like a full or broken disk, it refuses to store
 * while `$refusesWrites` is true and to delete while `$refusesDeletes` is true.
 */
final class MemorySessions implements SessionStore
{
    /** @var array<string, array<mixed>> */
    public private(set) array $values = [];

    /** @var list<int> the lifetime of each value, in the order of the writes */
    public private(set) array $lifetimes = [];

    /** @var list<string> the keys that were read */
    public private(set) array $reads = [];

    public bool $refusesWrites = false;

    public bool $refusesDeletes = false;

    /** Whether another request deletes each value just before this one does. */
    public bool $isRaced = false;

    #[Override]
    public function get(string $key): ?array
    {
        $this->reads[] = $key;

        return $this->values[$key] ?? null;
    }

    #[Override]
    public function set(string $key, array $value, int $seconds): void
    {
        if ($this->refusesWrites) {
            throw new RuntimeException('No space left.');
        }

        $this->values[$key] = $value;
        $this->lifetimes[] = $seconds;
    }

    #[Override]
    public function delete(string $key): bool
    {
        if ($this->refusesDeletes) {
            throw new RuntimeException('Read-only disk.');
        }

        $wasThere = isset($this->values[$key]);
        unset($this->values[$key]);

        return $wasThere && !$this->isRaced;
    }
}

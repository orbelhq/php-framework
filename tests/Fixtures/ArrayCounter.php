<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Cache\Counter;

/**
 * A counter in memory, which never expires a count.
 */
final class ArrayCounter implements Counter
{
    /** @var array<string, int> */
    public array $counts = [];

    public function increment(string $key, int $seconds): int
    {
        return $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }
}

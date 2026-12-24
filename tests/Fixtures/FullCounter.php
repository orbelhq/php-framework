<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Cache\Counter;
use Orbel\Cache\CounterFullException;
use Override;

/**
 * A counter in memory that takes some new keys of each family, the first word of a key, and no more.
 */
final class FullCounter implements Counter
{
    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /**
     * @param array<string, int> $free how many new keys each family takes
     */
    public function __construct(private readonly array $free) {}

    #[Override]
    public function increment(string $key, int $seconds): int
    {
        $family = explode('.', $key, 2)[0];
        $counts = ($this->counts[$family] ?? []) + [$key => 0];

        if (count($counts) > ($this->free[$family] ?? 0)) {
            throw new CounterFullException('Full.');
        }

        return $this->counts[$family][$key] = $counts[$key] + 1;
    }
}

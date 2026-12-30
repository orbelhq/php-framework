<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery;

use Orbel\Application\Caller;
use Orbel\Domain\ListOf;

/** Gives the lists that the test wants. */
final readonly class BreadQueries
{
    /** @param list<mixed> $stale */
    public function __construct(private array $stale = []) {}

    /** @return list<mixed> */
    #[ListOf(BreadId::class)]
    public function listStaleBread(Caller $caller): array
    {
        return $this->stale;
    }

    /** @return list<BreadId> */
    public function listWithoutItsClass(Caller $caller): array
    {
        return [];
    }

    /** @return list<BreadQueries> */
    #[ListOf(self::class)]
    public function listQueries(Caller $caller): array
    {
        return [];
    }

    /** @return list<BreadId> */
    #[ListOf(BreadId::class)]
    public function listWithoutItsCaller(string $oven): array
    {
        return [];
    }

    /** @return list<BreadId> */
    #[ListOf(BreadId::class)]
    public function listFrom(Caller $caller, string $oven): array
    {
        return [];
    }
}

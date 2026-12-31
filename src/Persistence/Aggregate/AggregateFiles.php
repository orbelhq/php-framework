<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

/**
 * Follows the files that an aggregate names, in the transaction that saves it.
 *
 * @internal
 */
interface AggregateFiles
{
    /**
     * @param list<string> $before the identifiers that the stored aggregate names
     * @param list<string> $after
     */
    public function follow(array $before, array $after): void;

    /** @param list<string> $ids the ones of an aggregate that goes away */
    public function remove(array $ids): void;
}

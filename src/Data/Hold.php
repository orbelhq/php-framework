<?php

declare(strict_types=1);

namespace Orbel\Data;

/**
 * Why a transaction holds a row: until its end, no other one changes nor deletes it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
enum Hold
{
    /**
     * PostgreSQL still lets another transaction add a row that refers to this one: two orders of a product, whose stock
     * each then changes, would otherwise block each other. The write of a unique column waits for such a row.
     */
    case Change;

    case Delete;

    /**
     * The end of the `SELECT` that holds the row. SQLite needs none: its transaction holds the whole database.
     */
    public function sql(string $driver): string
    {
        return match (true) {
            $driver === 'sqlite' => '',
            $driver === 'pgsql' && $this === self::Change => ' FOR NO KEY UPDATE',
            default => ' FOR UPDATE',
        };
    }
}

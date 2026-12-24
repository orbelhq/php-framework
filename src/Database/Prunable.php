<?php

declare(strict_types=1);

namespace Orbel\Database;

/**
 * Keeps rows for a time, in a table of the database: `orbel cache prune` and the workers delete those that are over.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
interface Prunable
{
    /**
     * Deletes the rows whose time is over.
     */
    public function deleteExpired(): void;
}

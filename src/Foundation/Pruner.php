<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Generator;
use Orbel\Cache\Cache;
use Orbel\Database\Prunable;
use Orbel\Filesystem\FilesystemException;
use PDOException;

/**
 * Deletes what has expired and that nothing reads again: the entries of the cache, then the rows of the sessions, of
 * the counts and of the idempotency keys that are in the database. What is still valid stays.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Pruner
{
    /**
     * @param Closure(): list<Prunable> $stores those of the API, found at each prune: one that cannot be built stops
     *                                          neither the start nor a request
     */
    public function __construct(private Cache $cache, private Closure $stores) {}

    /**
     * @return bool false when an entry of the cache could not be read or deleted: it is left for the next prune
     *
     * @throws FilesystemException when the folder of the cache cannot be listed
     * @throws PDOException when the database does not delete the rows
     */
    public function prune(): bool
    {
        $pass = $this->pass();

        while ($pass->valid()) {
            $pass->next();
        }

        return $pass->getReturn();
    }

    /**
     * The same, which stops after each file and each table: a worker goes on between two requests.
     *
     * @return Generator<int, null, void, bool>
     *
     * @throws FilesystemException when the folder of the cache cannot be listed
     * @throws PDOException when the database does not delete the rows
     */
    public function pass(): Generator
    {
        $pruned = yield from $this->cache->pruning();

        foreach (($this->stores)() as $store) {
            $store->deleteExpired();

            yield;
        }

        return $pruned;
    }
}

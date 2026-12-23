<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Cache\Cache;
use Orbel\Filesystem\FilesystemException;
use Orbel\Idempotency\Keys;
use Orbel\Routing\Endpoint;
use PDOException;

/**
 * Deletes what has expired and that nothing reads again: the entries of the cache, then the keys of the routes that are
 * `idempotent()`. What is still valid stays, such as a session.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Pruner
{
    public function __construct(private Application $app) {}

    /**
     * @return bool false when an entry of the cache could not be read or deleted: it is left for the next prune
     *
     * @throws FilesystemException when the folder of the cache cannot be listed
     * @throws PDOException when the database does not delete the keys
     */
    public function prune(): bool
    {
        $pruned = $this->app->container->make(Cache::class)->prune();
        $isIdempotent = static fn(Endpoint $endpoint): bool => $endpoint->route->isIdempotent;

        if (array_any($this->app->router->endpoints, $isIdempotent)) {
            $this->app->container->make(Keys::class)->deleteExpired();
        }

        return $pruned;
    }
}

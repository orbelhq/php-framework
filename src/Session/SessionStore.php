<?php

declare(strict_types=1);

namespace Orbel\Session;

use RuntimeException;

/**
 * Keeps the sessions for their time, under a key that is not their token. The cache is one, for one machine; for
 * several, give the container one that they share, {@see DatabaseSessions} or your own, such as Redis, in
 * `bootstrap/app.php`: `$app->container->instance(SessionStore::class, $store)`.
 *
 * It keeps each value until its time is over: one that drops them early may forget that a session has ended.
 */
interface SessionStore
{
    /**
     * @return array<mixed>|null null when there is nothing under the key, or its time is over
     *
     * @throws RuntimeException when it cannot be read
     */
    public function get(string $key): ?array;

    /**
     * @param array<mixed> $value what JSON can write
     *
     * @throws RuntimeException when it cannot be written
     */
    public function set(string $key, array $value, int $seconds): void;

    /**
     * Removes a key, and tells whether it was there: of two calls at once, one alone gets true.
     *
     * @throws RuntimeException when it cannot be removed
     */
    public function delete(string $key): bool;
}

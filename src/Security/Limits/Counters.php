<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use Orbel\Persistence\Transaction\Transaction;
use Orbel\Redis\RedisClient;

/**
 * Where the requests are counted.
 *
 * @internal
 */
final readonly class Counters
{
    /**
     * @param Counter $default for the limit of every route
     * @param Counter $routes for the limits that a route adds
     */
    private function __construct(public Counter $default, public Counter $routes) {}

    public static function inDatabase(Transaction $transaction): self
    {
        return new self(new MemoryCounter(new Servers($transaction)), new SqlCounter($transaction));
    }

    /** While Redis does not answer, these ones go on (H23). */
    public function inRedis(RedisClient $redis): self
    {
        return new self(new RedisCounter($redis, $this->default), new RedisCounter($redis, $this->routes));
    }
}

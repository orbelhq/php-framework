<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Cache\RedisClient;
use Orbel\Cache\RedisUrl;
use Orbel\Config\Settings;
use Orbel\Lock\LockStore;
use Orbel\Lock\RedisLocks;
use Orbel\Lock\SqlLocks;
use Orbel\Persistence\Transaction;
use Orbel\Security\Counters;

/**
 * Where the limits and the locks live, as the settings of the project want.
 *
 * @internal
 */
final readonly class ProjectStores
{
    public LockStore $locks;

    public Counters $counters;

    public function __construct(Settings $settings, Transaction $transaction)
    {
        $stores = $settings->stores;
        $inDatabase = Counters::inDatabase($transaction);
        $redis = $stores->redisUrl() === '' ? null : new RedisClient(RedisUrl::of($stores->redisUrl()));

        $this->locks = $redis !== null && $stores->locksInRedis()
            ? new RedisLocks($redis)
            : new SqlLocks($transaction);
        $this->counters = $redis !== null && $stores->countsInRedis() ? $inDatabase->inRedis($redis) : $inDatabase;
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Cache\RedisClient;
use Orbel\Cache\RedisUrl;
use Orbel\Config\CoreSettings;
use Orbel\Lock\LockStore;
use Orbel\Lock\RedisLocks;
use Orbel\Lock\SqlLocks;
use Orbel\Persistence\Transaction;
use Orbel\Security\Counters;

/**
 * Where the servers share what is not the business, as the settings of the project want.
 *
 * @internal
 */
final readonly class ProjectStores
{
    /** None in a project that gives no REDIS_URL. */
    public ?RedisClient $redis;

    public LockStore $locks;

    public Counters $counters;

    public function __construct(CoreSettings $settings, Transaction $transaction)
    {
        $stores = $settings->stores;
        $inDatabase = Counters::inDatabase($transaction);
        $this->redis = $stores->redisUrl() === '' ? null : new RedisClient(RedisUrl::of($stores->redisUrl()));

        $this->locks = $this->redis !== null && $stores->locksInRedis()
            ? new RedisLocks($this->redis)
            : new SqlLocks($transaction);
        $this->counters = $this->redis !== null && $stores->countsInRedis()
            ? $inDatabase->inRedis($this->redis)
            : $inDatabase;
    }
}

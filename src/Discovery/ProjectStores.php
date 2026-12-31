<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Cache\RedisClient;
use Orbel\Cache\RedisUrl;
use Orbel\Config\CoreSettings;
use Orbel\Files\ActionFiles;
use Orbel\Files\FileStore;
use Orbel\Files\LocalFileStore;
use Orbel\Files\StoredFiles;
use Orbel\Http\Server\Idempotency;
use Orbel\Http\Server\RedisIdempotency;
use Orbel\Http\Server\SqlIdempotency;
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

    /** None in a project that does not activate it. */
    public ?Idempotency $idempotency;

    public FileStore $fileStore;

    public StoredFiles $files;

    public ActionFiles $actionFiles;

    public function __construct(
        CoreSettings $settings,
        ProjectFolder $project,
        Transaction $transaction,
        Substitutes $substitutes,
    ) {
        $this->fileStore = $substitutes->fileStore ?? new LocalFileStore("{$project->root}/data/files");
        $this->files = new StoredFiles($transaction, $this->fileStore);
        $this->actionFiles = new ActionFiles($this->files);

        $stores = $settings->stores;
        $inDatabase = Counters::inDatabase($transaction);
        $this->redis = $stores->redisUrl() === '' ? null : new RedisClient(RedisUrl::of($stores->redisUrl()));

        $this->locks = $this->redis !== null && $stores->locksInRedis()
            ? new RedisLocks($this->redis)
            : new SqlLocks($transaction);
        $this->counters = $this->redis !== null && $stores->countsInRedis()
            ? $inDatabase->inRedis($this->redis)
            : $inDatabase;
        $this->idempotency = match (true) {
            $stores->keepsKeysInDatabase() => new SqlIdempotency($transaction, $substitutes->clock),
            $this->redis !== null && $stores->keepsKeysInRedis() => new RedisIdempotency($this->redis),
            default => null,
        };
    }
}

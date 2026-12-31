<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Config\CoreSettings;
use Orbel\Files\ActionFiles;
use Orbel\Files\FileStore;
use Orbel\Files\Filesystem\LocalFileStore;
use Orbel\Files\Filesystem\S3Bucket;
use Orbel\Files\Filesystem\S3Client;
use Orbel\Files\Filesystem\S3FileStore;
use Orbel\Files\StoredFiles;
use Orbel\Http\Server\Idempotency\Idempotency;
use Orbel\Http\Server\Idempotency\RedisIdempotency;
use Orbel\Http\Server\Idempotency\SqlIdempotency;
use Orbel\Lock\LockStore;
use Orbel\Lock\RedisLocks;
use Orbel\Lock\SqlLocks;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Redis\RedisClient;
use Orbel\Redis\RedisUrl;
use Orbel\Security\Limits\Counters;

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

    /** None in a project that keeps its files in its own folder. */
    private ?S3FileStore $s3;

    public FileStore $fileStore;

    public StoredFiles $files;

    public ActionFiles $actionFiles;

    public function __construct(
        CoreSettings $settings,
        ProjectFolder $project,
        Transaction $transaction,
        Substitutes $substitutes,
    ) {
        $this->s3 = self::s3($settings);
        $this->fileStore = $substitutes->fileStore
            ?? $this->s3
            ?? new LocalFileStore("{$project->root}/data/files");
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

    private static function s3(CoreSettings $settings): ?S3FileStore
    {
        $s3 = $settings->stores->s3OfTheFiles();

        return $s3 === null
            ? null
            : new S3FileStore(new S3Bucket(new S3Client($s3, $settings->allowedPrivateHosts())));
    }

    /** At the start, before anybody sends a file (B47). */
    public function refuseWrongSettings(): void
    {
        $this->s3?->refuseWrongSettings();
    }
}

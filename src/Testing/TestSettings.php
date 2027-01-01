<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Composition\Package\InstalledPackages;
use Orbel\Composition\Package\Packages;
use Orbel\Config\CoreSettings;
use Orbel\Persistence\Migration\TableModel;

/**
 * The settings of a project in a test, where the database keeps everything.
 *
 * @internal
 */
final readonly class TestSettings
{
    /** The usual limits would never end for a clock that does not move. */
    private const array USUAL = [
        'ENVIRONMENT' => 'local',
        'REQUESTS_PER_MINUTE' => '1000000',
        'SIGN_INS_PER_IP' => '1000000',
        'TRUSTED_PROXIES' => 'none',
    ];

    /** The tables that a project does not hold when another server keeps their lines. */
    private const array TABLES = [
        'CACHE_STORE' => TableModel::Cache,
        'IDEMPOTENCY_STORE' => TableModel::IdempotencyKeys,
        'SESSION_STORE' => TableModel::UserSessions,
        'LOCK_STORE' => null,
        'RATE_LIMIT_STORE' => null,
    ];

    public CoreSettings $core;

    /** @var list<TableModel> */
    public array $lentTables;

    /** @param array<string> $given the ones that the project chooses for its tests */
    public function __construct(array $given, EmptyDatabase $database)
    {
        $isElsewhere = static fn(string $store, string $name): bool
            => $store === 'redis' || ($store === 'memcached' && $name === 'CACHE_STORE');
        $elsewhere = array_filter(array_intersect_key($given, self::TABLES), $isElsewhere, ARRAY_FILTER_USE_BOTH);
        $this->lentTables = array_values(array_filter(array_intersect_key(self::TABLES, $elsewhere)));
        $this->core = new CoreSettings([
            ...self::USUAL,
            'LOG_LEVEL' => TestLogs::level(),
            'ENCRYPTION_KEY' => base64_encode(random_bytes(32)),
            'API_KEY_PREFIX' => 'test',
            'WEBHOOK_SENDING_KEY' => bin2hex(random_bytes(32)),
            ...Packages::testSettings(InstalledPackages::classes()),
            ...$given,
            ...array_map(static fn(): string => 'database', $elsewhere),
            'DATABASE_URL' => $database->address,
            'DATABASE_REPLICA_URL' => '',
            'REDIS_URL' => '',
        ]);
    }
}

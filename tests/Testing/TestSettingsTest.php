<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Config\CoreSettings;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Testing\EmptyDatabase;
use Orbel\Testing\TestSettings;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TestSettingsTest extends TestCase
{
    public function testNeedsNothingFromTheProject(): void
    {
        $settings = self::settings([]);

        $settings->check();

        self::assertTrue($settings->isLocal());
        self::assertCount(1, $settings->encryptionKeys());
    }

    public function testNoUsualLimitStopsATest(): void
    {
        $settings = self::settings([]);

        self::assertSame([1_000_000, 1_000_000], [$settings->requestsPerMinute(), $settings->signInsPerIp()]);
    }

    public function testTakesWhatTheProjectChooses(): void
    {
        self::assertSame(7, self::settings(['REQUESTS_PER_MINUTE' => '7'])->requestsPerMinute());
    }

    public function testNeverUsesTheDatabasesOfTheProject(): void
    {
        $database = new EmptyDatabase('', []);
        $given = ['DATABASE_URL' => 'sqlite:data/app.db', 'DATABASE_REPLICA_URL' => 'sqlite:data/copy.db'];

        $settings = new TestSettings($given, $database)->core;

        self::assertSame([$database->address, $database->address], [$settings->databaseUrl(), $settings->replicaUrl()]);
    }

    public function testKeepsInTheDatabaseWhatTheProjectKeepsInRedis(): void
    {
        $names = ['SESSION_STORE', 'LOCK_STORE', 'RATE_LIMIT_STORE', 'IDEMPOTENCY_STORE', 'CACHE_STORE'];
        $given = [...array_fill_keys($names, 'redis'), 'REDIS_URL' => 'redis://127.0.0.1:1'];

        $stores = self::settings($given)->stores;

        self::assertSame([false, false, false, true, 'database', ''], [
            $stores->keepsSessionsInRedis(),
            $stores->locksInRedis(),
            $stores->countsInRedis(),
            $stores->keepsKeysInDatabase(),
            $stores->cache(),
            $stores->redisUrl(),
        ]);
    }

    public function testLeavesAWrongPlaceToTheUsualCheck(): void
    {
        $this->expectExceptionMessage('SESSION_STORE is "memcached"');

        self::settings(['SESSION_STORE' => 'memcached'])->check();
    }

    /** @param list<TableModel> $lent */
    #[TestWith(['SESSION_STORE', 'redis', [TableModel::UserSessions]], 'the sessions')]
    #[TestWith(['IDEMPOTENCY_STORE', 'redis', [TableModel::IdempotencyKeys]], 'the idempotency')]
    #[TestWith(['CACHE_STORE', 'memcached', [TableModel::Cache]], 'the cache')]
    #[TestWith(['CACHE_STORE', 'database', []], 'a table that the project holds')]
    #[TestWith(['CACHE_STORE', 'file', []], 'a place of the project')]
    public function testLendsOnlyTheTablesThatTheProjectDoesNotNeed(string $name, string $store, array $lent): void
    {
        self::assertSame($lent, new TestSettings([$name => $store], new EmptyDatabase('', []))->lentTables);
    }

    /** @param array<string, string> $given */
    private static function settings(array $given): CoreSettings
    {
        return new TestSettings($given, new EmptyDatabase('', []))->core;
    }
}

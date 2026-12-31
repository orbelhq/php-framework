<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\S3Settings;
use Orbel\Config\SettingValues;
use Orbel\Config\StoreSettings;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StoreSettingsTest extends TestCase
{
    private const array S3 = [
        'S3_URL' => 'https://s3.example.com',
        'S3_REGION' => 'auto',
        'S3_BUCKET' => 'shop-files',
        'S3_ACCESS_KEY_ID' => 'shop',
        'S3_SECRET_ACCESS_KEY' => 'a-secret',
    ];

    private const string REDIS = 'redis://cache:6379';

    public function testUsesTheDatabaseWhenOnlyTheAddressOfRedisIsGiven(): void
    {
        $stores = self::stores(['REDIS_URL' => self::REDIS]);

        self::assertFalse($stores->countsInRedis());
        self::assertFalse($stores->locksInRedis());
    }

    public function testUsesRedisOnlyForWhatAsksForIt(): void
    {
        $stores = self::stores(['REDIS_URL' => self::REDIS, 'LOCK_STORE' => 'redis', 'RATE_LIMIT_STORE' => 'database']);

        self::assertTrue($stores->locksInRedis());
        self::assertFalse($stores->countsInRedis());
    }

    public function testKeepsTheFilesOnTheDiskUntilTheProjectWantsS3(): void
    {
        self::assertNull(self::stores(self::S3)->s3OfTheFiles());
    }

    public function testReadsTheFiveSettingsOfS3(): void
    {
        self::assertEquals(
            new S3Settings('https://s3.example.com', 'auto', 'shop-files', 'shop', 'a-secret'),
            self::stores(['FILE_STORE' => 's3', ...self::S3])->s3OfTheFiles(),
        );
    }

    #[TestWith(['S3_URL'])]
    #[TestWith(['S3_REGION'])]
    #[TestWith(['S3_BUCKET'])]
    #[TestWith(['S3_ACCESS_KEY_ID'])]
    #[TestWith(['S3_SECRET_ACCESS_KEY'])]
    public function testNamesTheSettingThatS3Misses(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("FILE_STORE is \"s3\", so {$name} is needed.");

        self::stores(['FILE_STORE' => 's3', ...array_diff_key(self::S3, [$name => ''])])->check();
    }

    public function testNamesTheStoresOfFiles(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('FILE_STORE is "r2". Write one of these words: local, s3');

        self::stores(['FILE_STORE' => 'r2'])->check();
    }

    #[TestWith(['RATE_LIMIT_STORE'])]
    #[TestWith(['LOCK_STORE'])]
    #[TestWith(['SESSION_STORE'])]
    #[TestWith(['IDEMPOTENCY_STORE'])]
    public function testNamesTheWordsThatAStoreAccepts(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("{$name} is \"memcached\". Write one of these words: database, redis");

        self::stores([$name => 'memcached'])->check();
    }

    #[TestWith(['RATE_LIMIT_STORE'])]
    #[TestWith(['LOCK_STORE'])]
    #[TestWith(['SESSION_STORE'])]
    #[TestWith(['IDEMPOTENCY_STORE'])]
    public function testRefusesRedisWithoutItsAddress(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("{$name} is \"redis\", so REDIS_URL is needed.");

        self::stores([$name => 'redis'])->check();
    }

    #[TestWith(['redis', 'REDIS_URL'])]
    #[TestWith(['memcached', 'MEMCACHED_URL'])]
    public function testRefusesACacheWithoutItsAddress(string $store, string $address): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("CACHE_STORE is \"{$store}\", so {$address} is needed.");

        self::stores(['CACHE_STORE' => $store])->check();
    }

    public function testKeepsTheSessionsInTheDatabaseUntilTheProjectWantsRedis(): void
    {
        $address = ['REDIS_URL' => self::REDIS];

        self::assertFalse(self::stores($address)->keepsSessionsInRedis());
        self::assertTrue(self::stores([...$address, 'SESSION_STORE' => 'redis'])->keepsSessionsInRedis());
    }

    /** @param list<bool> $expected */
    #[TestWith(['', [false, false]], 'nowhere')]
    #[TestWith(['database', [true, false]])]
    #[TestWith(['redis', [false, true]])]
    public function testKeepsTheKeysInOnePlace(string $store, array $expected): void
    {
        $stores = self::stores(['REDIS_URL' => self::REDIS, 'IDEMPOTENCY_STORE' => $store]);

        self::assertSame($expected, [$stores->keepsKeysInDatabase(), $stores->keepsKeysInRedis()]);
    }

    /** @param array<string, string> $values */
    private static function stores(array $values): StoreSettings
    {
        return new StoreSettings(new SettingValues($values));
    }
}

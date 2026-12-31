<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;

/**
 * Where the project keeps what its servers share.
 *
 * @internal
 */
final readonly class StoreSettings
{
    /** The words that the core knows for the cache. A project can add its own (K19). */
    public const array OF_THE_CACHE = ['database', 'redis', 'memcached'];

    public function __construct(private SettingValues $values) {}

    public function check(): void
    {
        $this->keepsKeysInRedis();
        $this->keepsSessionsInRedis();
        $this->countsInRedis();
        $this->locksInRedis();
        $this->s3OfTheFiles();
        $this->s3OfTheBackups();
        $this->refuseWithoutAddress(SettingName::CacheStore, $this->cache());
    }

    /** Without this setting, the API keeps no Idempotency-Key. */
    public function keepsKeysInDatabase(): bool
    {
        return $this->values->text(SettingName::IdempotencyStore) !== '' && !$this->keepsKeysInRedis();
    }

    public function keepsKeysInRedis(): bool
    {
        return $this->isRedis(SettingName::IdempotencyStore);
    }

    public function keepsSessionsInRedis(): bool
    {
        return $this->isRedis(SettingName::SessionStore);
    }

    public function countsInRedis(): bool
    {
        return $this->isRedis(SettingName::RateLimitStore);
    }

    public function locksInRedis(): bool
    {
        return $this->isRedis(SettingName::LockStore);
    }

    /** @return string empty when the project has no cache (R4) */
    public function cache(): string
    {
        return $this->values->text(SettingName::CacheStore);
    }

    /** Alone, it chooses nothing (R7). */
    public function memcachedUrl(): string
    {
        return $this->values->text(SettingName::MemcachedUrl);
    }

    /** Alone, it chooses nothing (R1). */
    public function redisUrl(): string
    {
        return $this->values->text(SettingName::RedisUrl);
    }

    /** @return ?S3Settings null when the files stay in the folder of this server (B47) */
    public function s3OfTheFiles(): ?S3Settings
    {
        return $this->s3Of(SettingName::FileStore, 'shop-files');
    }

    /** @return ?S3Settings null when the copies of the database stay in the folder `backups` (G5) */
    public function s3OfTheBackups(): ?S3Settings
    {
        return $this->s3Of(SettingName::BackupStore, 'shop-backups');
    }

    private function s3Of(SettingName $store, string $bucket): ?S3Settings
    {
        if ($this->word($store, ['local', 's3']) === 'local') {
            return null;
        }

        $needed = fn(SettingName $name, string $example): string => $this->neededBy($store, $name, $example);

        return new S3Settings(
            $needed(SettingName::S3Url, 'https://s3.eu-west-3.amazonaws.com'),
            $needed(SettingName::S3Region, 'eu-west-3, or auto for R2'),
            $needed(SettingName::S3Bucket, $bucket),
            $needed(SettingName::S3AccessKeyId, 'AKIA…'),
            $needed(SettingName::S3SecretAccessKey, 'the one that your provider gave'),
        );
    }

    private function isRedis(SettingName $name): bool
    {
        $store = $this->word($name, ['database', 'redis']);
        $this->refuseWithoutAddress($name, $store);

        return $store === 'redis';
    }

    /** @param non-empty-list<string> $accepted the usual one first */
    private function word(SettingName $name, array $accepted): string
    {
        $given = $this->values->text($name, $accepted[0]);

        return in_array($given, $accepted, true) ? $given : throw new InvalidArgumentException(
            "{$name->value} is \"{$given}\". Write one of these words: " . implode(', ', $accepted) . ' (K19).',
        );
    }

    private function neededBy(SettingName $store, SettingName $name, string $example): string
    {
        $given = $this->values->text($name);

        return $given !== '' ? $given : throw new InvalidArgumentException(
            "{$store->value} is \"s3\", so {$name->value} is needed. Write it in .env, such as {$example} (B47, G12).",
        );
    }

    private function refuseWithoutAddress(SettingName $name, string $store): void
    {
        [$address, $example] = match ($store) {
            'redis' => [SettingName::RedisUrl, 'redis://host:6379 (R1)'],
            'memcached' => [SettingName::MemcachedUrl, 'memcached://host:11211 (R7)'],
            default => [null, ''],
        };

        if ($address !== null && $this->values->text($address) === '') {
            throw new InvalidArgumentException(
                "{$name->value} is \"{$store}\", so {$address->value} is needed. Write it in .env, such as {$example}.",
            );
        }
    }
}

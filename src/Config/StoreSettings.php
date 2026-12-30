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

    private const array WORDS = ['database', 'redis'];

    public function __construct(private SettingValues $values) {}

    public function check(): void
    {
        $this->keepsKeysInRedis();
        $this->keepsSessionsInRedis();
        $this->countsInRedis();
        $this->locksInRedis();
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

    private function isRedis(SettingName $name): bool
    {
        $store = $this->values->text($name, 'database');

        if (!in_array($store, self::WORDS, true)) {
            throw new InvalidArgumentException(
                "{$name->value} is \"{$store}\". Write one of these words: " . implode(', ', self::WORDS) . ' (K19).',
            );
        }

        $this->refuseWithoutAddress($name, $store);

        return $store === 'redis';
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

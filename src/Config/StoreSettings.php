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
    private const array WORDS = ['database', 'redis'];

    public function __construct(private SettingValues $values) {}

    public function check(): void
    {
        $this->keepsKeysInRedis();
        $this->sessions();
        $this->countsInRedis();
        $this->locksInRedis();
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

    public function sessions(): string
    {
        if ($this->isRedis(SettingName::SessionStore)) {
            throw new InvalidArgumentException(
                'SESSION_STORE is "redis", and this version only keeps the sessions in the database. '
                . 'Write database, or remove the line (J12).',
            );
        }

        return 'database';
    }

    public function countsInRedis(): bool
    {
        return $this->isRedis(SettingName::RateLimitStore);
    }

    public function locksInRedis(): bool
    {
        return $this->isRedis(SettingName::LockStore);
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

        if ($store === 'redis' && $this->redisUrl() === '') {
            throw new InvalidArgumentException(
                "{$name->value} is \"redis\", so REDIS_URL is needed. "
                . 'Write it in .env, such as redis://host:6379 (R1).',
            );
        }

        return $store === 'redis';
    }
}

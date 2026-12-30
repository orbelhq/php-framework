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
        $this->isIdempotencyEnabled();
        $this->sessions();
        $this->countsInRedis();
        $this->locksInRedis();
    }

    public function isIdempotencyEnabled(): bool
    {
        if ($this->values->text(SettingName::IdempotencyStore) === '') {
            return false;
        }

        $this->refuseRedis(SettingName::IdempotencyStore, 'keeps the keys', 'T2');

        return true;
    }

    public function sessions(): string
    {
        $this->refuseRedis(SettingName::SessionStore, 'keeps the sessions', 'J12');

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

    private function refuseRedis(SettingName $name, string $work, string $rule): void
    {
        if ($this->isRedis($name)) {
            throw new InvalidArgumentException(
                "{$name->value} is \"redis\", and this version only {$work} in the database. "
                . "Write database, or remove the line ({$rule}).",
            );
        }
    }
}

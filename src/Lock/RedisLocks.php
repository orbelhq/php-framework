<?php

declare(strict_types=1);

namespace Orbel\Lock;

use Orbel\Redis\RedisClient;
use Orbel\Redis\RedisUnavailable;
use Override;
use Redis;

/** @internal */
final readonly class RedisLocks implements LockStore
{
    /** As long as the wait for an answer: a silent Redis can take the lock later, when nobody waits for it any more. */
    private const int SECONDS_UNTIL_THE_ANSWER = 1;

    private const string EXTEND = <<<'LUA'
        return redis.call('GET', KEYS[1]) == ARGV[1] and redis.call('EXPIRE', KEYS[1], ARGV[2])
        LUA;

    private const string RELEASE = <<<'LUA'
        if redis.call('GET', KEYS[1]) == ARGV[1] then redis.call('DEL', KEYS[1]) end
        LUA;

    private const string KEEP = <<<'LUA'
        if redis.call('GET', KEYS[1]) ~= ARGV[1] then return false end
        if redis.call('RENAMENX', KEYS[1], KEYS[2]) == 0 then return redis.call('DEL', KEYS[1]) end
        return redis.call('EXPIRE', KEYS[2], ARGV[2])
        LUA;

    public function __construct(private RedisClient $redis) {}

    /** In the database, two programs would believe that they both have it, so a silent Redis refuses (R5). */
    #[Override]
    public function take(string $name, string $owner, int $seconds): void
    {
        try {
            $isTaken = $this->tryTake($name, $owner, $seconds);
        } catch (RedisUnavailable $error) {
            throw LockTaken::unknown($name, $error);
        }

        if (!$isTaken) {
            throw LockTaken::byAnother($name);
        }
    }

    /** @throws RedisUnavailable */
    public function tryTake(string $name, string $owner, int $seconds): bool
    {
        $take = static fn(Redis $redis): bool
            => $redis->set("lock:{$name}", $owner, ['nx', 'ex' => self::SECONDS_UNTIL_THE_ANSWER]) === true;

        return $this->redis->ask($take) && $this->extend($name, $owner, $seconds);
    }

    /**
     * @return bool whether this owner still has it
     * @throws RedisUnavailable
     */
    public function extend(string $name, string $owner, int $seconds): bool
    {
        $extend = static fn(Redis $redis): bool
            => $redis->eval(self::EXTEND, ["lock:{$name}", $owner, $seconds], 1) === 1;

        return $this->redis->ask($extend);
    }

    /**
     * The lock becomes a value of this name, unless there is one.
     *
     * A full Redis refuses a new value, but still renames one.
     *
     * @return bool whether this owner still had it
     * @throws RedisUnavailable
     */
    public function turnIntoValue(string $name, string $owner, int $seconds): bool
    {
        $keep = static fn(Redis $redis): bool
            => $redis->eval(self::KEEP, ["lock:{$name}", $name, $owner, $seconds], 2) === 1;

        return $this->redis->ask($keep);
    }

    #[Override]
    public function release(string $name, string $owner): void
    {
        $this->redis->ask(static fn(Redis $redis): mixed => $redis->eval(self::RELEASE, ["lock:{$name}", $owner], 1));
    }
}

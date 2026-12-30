<?php

declare(strict_types=1);

namespace Orbel\Lock;

use Orbel\Cache\RedisClient;
use Orbel\Cache\RedisUnavailable;
use Override;
use Redis;

/** @internal */
final readonly class RedisLocks implements LockStore
{
    /** As long as the wait for an answer: a silent Redis can take the lock later, when nobody waits for it any more. */
    private const int SECONDS_UNTIL_THE_ANSWER = 1;

    private const string KEEP = <<<'LUA'
        return redis.call('GET', KEYS[1]) == ARGV[1] and redis.call('EXPIRE', KEYS[1], ARGV[2])
        LUA;

    private const string RELEASE = <<<'LUA'
        if redis.call('GET', KEYS[1]) == ARGV[1] then redis.call('DEL', KEYS[1]) end
        LUA;

    public function __construct(private RedisClient $redis) {}

    /** In the database, two programs would believe that they both have it, so a silent Redis refuses (R5). */
    #[Override]
    public function take(string $name, string $owner, int $seconds): void
    {
        $take = static fn(Redis $redis): bool
            => $redis->set("lock:{$name}", $owner, ['nx', 'ex' => self::SECONDS_UNTIL_THE_ANSWER]) === true;
        $keep = static fn(Redis $redis): bool
            => $redis->eval(self::KEEP, ["lock:{$name}", $owner, $seconds], 1) === 1;

        try {
            $isTaken = !$this->redis->ask($take) || !$this->redis->ask($keep);
        } catch (RedisUnavailable $error) {
            throw LockTaken::unknown($name, $error);
        }

        if ($isTaken) {
            throw LockTaken::byAnother($name);
        }
    }

    #[Override]
    public function release(string $name, string $owner): void
    {
        $this->redis->ask(static fn(Redis $redis): mixed => $redis->eval(self::RELEASE, ["lock:{$name}", $owner], 1));
    }
}

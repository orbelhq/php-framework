<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use DateTimeImmutable;
use Orbel\Redis\RedisClient;
use Orbel\Redis\RedisUnavailable;
use Override;
use Redis;

/**
 * Counts in Redis for all the servers together, and elsewhere while Redis does not answer.
 *
 * @internal
 */
final readonly class RedisCounter implements Counter
{
    /** In one step, so that no count stays without an end. */
    private const string COUNT = <<<'LUA'
        local total = redis.call('INCR', KEYS[1])
        if total == 1 then redis.call('EXPIRE', KEYS[1], ARGV[1]) end
        return {total, redis.call('TTL', KEYS[1])}
        LUA;

    public function __construct(private RedisClient $redis, private Counter $otherwise) {}

    #[Override]
    public function count(Limit $limit, string $key, DateTimeImmutable $now): Quota
    {
        // Only a hash is stored (H21).
        $name = 'limit:' . hash('sha256', "{$limit->name} {$key}");
        $count = static fn(Redis $redis): mixed => $redis->eval(self::COUNT, [$name, $limit->seconds], 1);

        try {
            $answer = (array) $this->redis->ask($count);
        } catch (RedisUnavailable) {
            $answer = [];
        }

        [$total, $secondsLeft] = [$answer[0] ?? null, $answer[1] ?? null];

        return is_int($total) && is_int($secondsLeft)
            ? new Quota($limit, $total, max(1, $secondsLeft))
            : $this->otherwise->count($limit, $key, $now);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Orbel\Redis\RedisClient;
use Orbel\Redis\RedisUnavailable;
use Override;
use Redis;

/** @internal */
final readonly class RedisStore implements CacheDriver
{
    public function __construct(private RedisClient $redis) {}

    #[Override]
    public function read(string $name): ?string
    {
        $text = $this->ask(static fn(Redis $redis): mixed => $redis->get(self::keyOf($name)));

        return is_string($text) ? $text : null;
    }

    #[Override]
    public function write(string $name, string $text, int $seconds): void
    {
        $this->ask(static fn(Redis $redis): mixed => $redis->set(self::keyOf($name), $text, ['ex' => $seconds]));
    }

    #[Override]
    public function remove(string $name): void
    {
        $this->ask(static fn(Redis $redis): mixed => $redis->del(self::keyOf($name)));
    }

    #[Override]
    public function takeTurn(string $name, int $seconds): ?bool
    {
        return $this->ask(static fn(Redis $redis): bool
            => $redis->set(self::turnOf($name), '', ['nx', 'ex' => $seconds]) === true);
    }

    #[Override]
    public function endTurn(string $name): void
    {
        $this->ask(static fn(Redis $redis): mixed => $redis->del(self::turnOf($name)));
    }

    /**
     * @template T
     * @param Closure(Redis): T $question
     * @return ?T null when Redis fails: its client has already said so
     */
    private function ask(Closure $question): mixed
    {
        try {
            return $this->redis->ask($question);
        } catch (RedisUnavailable) {
            return null;
        }
    }

    private static function keyOf(string $name): string
    {
        return "cache:{$name}";
    }

    private static function turnOf(string $name): string
    {
        return "cache-turn:{$name}";
    }
}

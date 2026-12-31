<?php

declare(strict_types=1);

namespace Orbel\Tests\Redis;

use Orbel\Redis\RedisClient;
use Orbel\Redis\RedisUrl;
use Redis;

/** The real Redis of the tests, which `REDIS_URL` names. */
final readonly class TestRedis
{
    public Redis $server;

    private function __construct(public string $url)
    {
        $parts = RedisUrl::of($url);
        $this->server = new Redis();
        $this->server->connect($parts->host, $parts->port);
        $this->server->select($parts->database);
    }

    public static function empty(): self
    {
        apcu_clear_cache();
        $redis = new self(getenv('REDIS_URL') . '/9');
        $redis->hasRoom();
        $redis->server->flushDB();

        return $redis;
    }

    /** Another connection to the same Redis. */
    public static function at(string $url): self
    {
        return new self($url);
    }

    /** Nobody answers there. */
    public static function closed(): RedisClient
    {
        apcu_clear_cache();

        return new RedisClient(RedisUrl::of('redis://127.0.0.1:1'));
    }

    public function client(): RedisClient
    {
        return new RedisClient(RedisUrl::of($this->url));
    }

    public function isFull(): void
    {
        $this->server->config('SET', 'maxmemory', '1');
    }

    public function hasRoom(): void
    {
        $this->server->config('SET', 'maxmemory', '0');
    }

    /** It accepts the connections and the questions, and only answers them after this time. */
    public function isFrozen(float $seconds): void
    {
        $work = "local start = os.clock() while os.clock() - start < {$seconds} do end";
        $parts = RedisUrl::of($this->url);
        $busy = stream_socket_client("tcp://{$parts->host}:{$parts->port}");

        if ($busy !== false) {
            fwrite($busy, "EVAL \"{$work}\" 0\r\n");
        }

        usleep(50_000);
    }

    /** @return array<string, int> the seconds that each key has left */
    public function lives(): array
    {
        $lives = [];

        foreach ($this->server->keys('*') as $key) {
            $lives[$key] = $this->server->ttl($key);
        }

        return $lives;
    }
}

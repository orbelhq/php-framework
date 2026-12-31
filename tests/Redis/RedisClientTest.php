<?php

declare(strict_types=1);

namespace Orbel\Tests\Redis;

use Closure;
use Orbel\Redis\RedisClient;
use Orbel\Redis\RedisUnavailable;
use Orbel\Redis\RedisUrl;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Redis;

final class RedisClientTest extends TestCase
{
    public function testUsesTheDatabaseOfItsAddress(): void
    {
        $redis = TestRedis::empty();

        $redis->client()->ask(self::write(...));

        self::assertSame('here', $redis->server->get('place'));
    }

    public function testWaitsOneSecondForAFrozenRedis(): void
    {
        $redis = TestRedis::empty();
        $client = $redis->client();
        $client->ask(self::write(...));
        $redis->isFrozen(seconds: 1.5);

        $waited = self::secondsOf(static fn() => self::refusal($client));
        usleep(600_000);

        self::assertEqualsWithDelta(1.0, $waited, 0.3);
    }

    public function testLeavesASilentRedisAlone(): void
    {
        $redis = TestRedis::empty();
        self::refusal(new RedisClient(RedisUrl::of('redis://127.0.0.1:1')));

        self::refusal($redis->client());

        self::assertFalse($redis->server->get('place'));
    }

    public function testConnectsAgainAfterTheRest(): void
    {
        apcu_clear_cache();
        $address = Service::closed();
        $stopped = DyingRedis::at($address, 'leaves');
        $client = self::lost($address);
        self::refusal($client);
        $stopped->stop();
        $started = DyingRedis::at($address, 'leaves');
        apcu_clear_cache();

        $answer = $client->ask(static fn(): string => 'answered');
        $started->stop();

        self::assertSame('answered', $answer);
    }

    public function testSaysOnceThatRedisIsSilent(): void
    {
        $client = TestRedis::closed();
        $logs = Reader::ofTheLogs();

        self::refusal($client);
        self::refusal($client);

        self::assertSame([['warn', 'redis.failed']], self::events($logs));
    }

    #[TestWith(['stays'], 'when its machine is lost')]
    #[TestWith(['leaves'], 'when it stopped')]
    public function testWaitsOneSecondWhenAnOpenConnectionIsLost(string $end): void
    {
        apcu_clear_cache();
        $address = Service::closed();
        $redis = DyingRedis::at($address, $end);
        $client = self::lost($address);
        $logs = Reader::ofTheLogs();

        $waited = self::secondsOf(static fn() => self::refusal($client));
        $redis->stop();

        self::assertLessThan(1.5, $waited);
        self::assertSame([['warn', 'redis.failed']], self::events($logs));
    }

    public function testSaysOnceThatRedisIsFull(): void
    {
        $redis = TestRedis::empty();
        $client = $redis->client();
        $logs = Reader::ofTheLogs();
        $redis->isFull();

        self::refusal($client);
        self::refusal($client);
        $redis->hasRoom();

        self::assertSame([['warn', 'redis.refused']], self::events($logs));
    }

    public function testStillReadsWhenRedisIsFull(): void
    {
        $redis = TestRedis::empty();
        $client = $redis->client();
        $client->ask(self::write(...));
        $redis->isFull();
        self::refusal($client);

        $read = $client->ask(static fn(Redis $server): mixed => $server->get('place'));
        $redis->hasRoom();

        self::assertSame('here', $read);
    }

    public function testRefusesADatabaseThatDoesNotExist(): void
    {
        $redis = TestRedis::empty();
        $redis->server->select(0);
        $redis->server->del('place');

        self::refusal(new RedisClient(RedisUrl::of((string) preg_replace('#/9\z#', '/9999', $redis->url))));

        self::assertFalse($redis->server->get('place'));
    }

    public function testKeepsThePasswordOutOfTheLogs(): void
    {
        $url = str_replace('redis://', 'redis://ann:secret@', TestRedis::empty()->url);
        $logs = Reader::ofTheLogs();

        self::refusal(new RedisClient(RedisUrl::of($url)));

        $lines = (string) json_encode($logs->lines());
        self::assertStringContainsString('WRONGPASS', $lines);
        self::assertStringNotContainsString('secret', $lines);
    }

    /** Its connection was open, and closed since. */
    private static function lost(string $address): RedisClient
    {
        $client = new RedisClient(RedisUrl::of("redis://{$address}"));
        $client->ask(static fn(): bool => true);
        usleep(100_000);

        return $client;
    }

    private static function write(Redis $server): bool
    {
        return $server->set('place', 'here') === true;
    }

    private static function refusal(RedisClient $client): void
    {
        try {
            $isAccepted = $client->ask(self::write(...));
        } catch (RedisUnavailable) {
            $isAccepted = false;
        }

        self::assertFalse($isAccepted);
    }

    private static function secondsOf(Closure $work): float
    {
        $start = microtime(true);
        $work();

        return microtime(true) - $start;
    }

    /** @return list<array{mixed, mixed}> */
    private static function events(Reader $logs): array
    {
        return array_map(
            static fn(array $line): array => [$line['level'] ?? null, $line['event.name'] ?? null],
            $logs->lines(),
        );
    }
}

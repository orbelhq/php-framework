<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Idempotency;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\Idempotency\RedisIdempotency;
use Orbel\Lock\RedisLocks;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Tests\Http\Server\CrateSite;
use Orbel\Tests\Http\Server\KeyOfARequest;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RedisIdempotencyTest extends TestCase
{
    private const string KEY = '01a2bf1d-e9d1-7391-8617-055f7d613e48';

    public function testDoesOnceARequestThatComesTwiceWithItsKey(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = CrateSite::on($base, TestRedis::empty()->client());

        $first = self::add($site, 'Books');
        $second = self::add($site, 'Books');

        self::assertSame([201, 201], [$first->status, $second->status]);
        self::assertSame($first->content, $second->content);
        self::assertSame(['Books'], CrateSite::labels($base));
    }

    public function testKeepsForADayWhatNobodyCanRead(): void
    {
        $redis = TestRedis::empty();
        self::add(CrateSite::on(TestDatabase::withCrates('sqlite:'), $redis->client()), 'Books');

        $lives = $redis->lives();
        $name = implode('', array_keys($lives));
        $value = $redis->server->get($name);
        $kept = $name . (is_string($value) ? base64_decode(substr($value, 65), true) : self::fail('Nothing is kept.'));

        self::assertCount(1, $lives);
        self::assertEqualsWithDelta(86_400, $lives[$name] ?? 0, 2);
        self::assertStringNotContainsString(self::KEY, $kept);
        self::assertStringNotContainsString('Books', $kept);
    }

    public function testRefusesAKeyThatAnotherRequestUsed(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $site = CrateSite::on($base, TestRedis::empty()->client());
        self::add($site, 'Books');

        self::assertAnswers(422, 'idempotency_key_reused', self::add($site, 'Toys'));
        self::assertSame(['Books'], CrateSite::labels($base));
    }

    public function testDoesNotKeepTheKeyOfARequestThatFailed(): void
    {
        $site = CrateSite::on(TestDatabase::withCrates('sqlite:'), TestRedis::empty()->client());
        $site->call('POST /v1/crates', '{"label":"Books","fails":true}', ['idempotency-key' => self::KEY]);

        self::assertSame(201, self::add($site, 'Toys')->status);
    }

    public function testWaitsForTheResponseOfTheFirstRequest(): void
    {
        $redis = TestRedis::empty();
        self::firstRequest($redis);
        $response = json_encode(new OutgoingResponse(201, 'the first'), JSON_THROW_ON_ERROR);
        $key = KeyOfARequest::to('/v1/crates', self::KEY);
        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, static fn(): mixed => TestRedis::at($redis->url)->server->set(
            "idempotency:{$key->hash}",
            "{$key->requestHash} {$key->encrypter->encrypt($response)}",
        ));
        pcntl_alarm(1);

        $second = self::doOnce($redis, static fn(): OutgoingResponse => self::fail('The work is done twice.'));

        self::assertSame('the first', $second->content);
    }

    public function testWaitsFiveSecondsForTheFirstRequest(): void
    {
        $redis = TestRedis::empty();
        self::firstRequest($redis);
        $start = hrtime(true);

        try {
            self::doOnce($redis, static fn(): OutgoingResponse => self::fail('The work is done twice.'));
            self::fail('Nobody waits for the first request.');
        } catch (Problem $refusal) {
            self::assertSame('busy', $refusal->errorCode);
            self::assertEqualsWithDelta(5, (hrtime(true) - $start) / 1e9, 0.5);
        }
    }

    public function testRefusesTheOthersUntilItsRequestCannotRunAnyMore(): void
    {
        $redis = TestRedis::empty();

        $lives = self::doOnce(
            $redis,
            static fn(): OutgoingResponse => new OutgoingResponse(200, implode(' ', $redis->lives())),
        );

        self::assertEqualsWithDelta(30 + 10 + 10 + 5, (int) $lives->content, 1);
    }

    public function testRefusesTheOthersForADayWhenNobodyKnowsWhatIsStored(): void
    {
        $redis = TestRedis::empty();
        $lost = new DatabaseError(Failure::CommitUnknown, new SqlError('08006', 'closed'), 'COMMIT');

        try {
            self::doOnce($redis, static fn(): never => throw $lost);
            self::fail('The caller does not know it.');
        } catch (DatabaseError) {
            self::assertEqualsWithDelta(86_400, (int) implode(' ', $redis->lives()), 2);
        }

        self::assertRefusesTheResultAsUnknown($redis);
    }

    public function testDoesNothingWithoutRedis(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        self::assertAnswers(503, 'busy', self::add(CrateSite::on($base, TestRedis::closed()), 'Books'));
        self::assertSame([], CrateSite::labels($base));
    }

    public function testGivesAStoredResponseWhenRedisIsFull(): void
    {
        $redis = TestRedis::empty();
        $site = CrateSite::on(TestDatabase::withCrates('sqlite:'), $redis->client());
        self::add($site, 'Books');
        $redis->isFull();

        $known = self::add($site, 'Books');
        $new = $site->call('POST /v1/crates', '{"label":"Toys"}', ['idempotency-key' => strrev(self::KEY)]);
        $redis->hasRoom();

        self::assertSame([201, 503], [$known->status, $new->status]);
    }

    public function testRefusesTheOthersForADayWhenTheResponseIsNotStored(): void
    {
        $redis = TestRedis::empty();
        $response = self::doOnce($redis, static function () use ($redis): OutgoingResponse {
            $redis->isFull();

            return new OutgoingResponse(201);
        });
        $redis->hasRoom();

        self::assertSame(201, $response->status);
        self::assertEqualsWithDelta(86_400, (int) implode(' ', $redis->lives()), 2);
        self::assertRefusesTheResultAsUnknown($redis);
    }

    public function testSaysWhyTheWorkFailedWhenRedisIsLostToo(): void
    {
        $redis = TestRedis::empty();
        Reader::ofTheLogs();

        $this->expectExceptionMessage('The work fails.');

        self::doOnce($redis, static function () use ($redis): never {
            $redis->isFrozen(seconds: 1.2);

            throw new RuntimeException('The work fails.');
        });
    }

    private static function assertRefusesTheResultAsUnknown(TestRedis $redis): void
    {
        $answer = null;

        try {
            self::doOnce($redis, static fn(): OutgoingResponse => self::fail('The work is done twice.'));
        } catch (Problem $refusal) {
            $answer = $refusal->response();
        }

        self::assertSame([409, 'idempotency_result_unknown'], [$answer?->status, $answer?->errorCode]);
        self::assertArrayNotHasKey('Retry-After', $answer->headers ?? []);
        self::assertCount(1, $redis->lives());
    }

    private static function firstRequest(TestRedis $redis): void
    {
        $name = 'idempotency:' . KeyOfARequest::to('/v1/crates', self::KEY)->hash;
        new RedisLocks($redis->client())->take($name, 'the first request', 60);
    }

    /** @param Closure(): OutgoingResponse $action */
    private static function doOnce(TestRedis $redis, Closure $action): OutgoingResponse
    {
        $inTransaction = static fn(Closure $work): OutgoingResponse => $work();
        $key = KeyOfARequest::to('/v1/crates', self::KEY);

        return new RedisIdempotency($redis->client())->once($key, $inTransaction, $action);
    }

    private static function add(Site $site, string $label): OutgoingResponse
    {
        return $site->call('POST /v1/crates', "{\"label\":\"{$label}\"}", ['idempotency-key' => self::KEY]);
    }

    private static function assertAnswers(int $status, string $errorCode, OutgoingResponse $response): void
    {
        self::assertSame([$status, $errorCode], [$response->status, $response->errorCode]);
    }
}

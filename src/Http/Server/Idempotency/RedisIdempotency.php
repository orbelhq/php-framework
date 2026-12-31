<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Idempotency;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Lock\RedisLocks;
use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Redis\RedisClient;
use Orbel\Redis\RedisUnavailable;
use Override;
use Redis;
use Throwable;

/**
 * Keeps the responses in Redis, outside of the transaction.
 *
 * When the server or Redis stops between both, a request can be done twice (T2).
 *
 * @internal
 */
final readonly class RedisIdempotency implements Idempotency
{
    private const int LIFETIME = 86_400;

    /** As for a line that another transaction holds. */
    private const int SECONDS_TO_WAIT = 5;

    private const int MICROSECONDS_BETWEEN_LOOKS = 50_000;

    private RedisLocks $locks;

    public function __construct(private RedisClient $redis)
    {
        $this->locks = new RedisLocks($redis);
    }

    #[Override]
    public function once(IdempotencyKey $key, Closure $transaction, Closure $action): OutgoingResponse
    {
        $owner = bin2hex(random_bytes(16));
        $end = hrtime(true) + self::SECONDS_TO_WAIT * 1_000_000_000;

        do {
            $first = $this->find($key);

            if ($first !== null) {
                return $first->read($key);
            }

            if ($this->locks->tryTake(self::nameOf($key), $owner, $key->secondsToAnswer)) {
                return $this->answer($key, $owner, static fn(): OutgoingResponse => $transaction($action));
            }

            usleep(self::MICROSECONDS_BETWEEN_LOOKS);
        } while (hrtime(true) < $end);

        throw Problem::busy();
    }

    /** @param Closure(): OutgoingResponse $work */
    private function answer(IdempotencyKey $key, string $owner, Closure $work): OutgoingResponse
    {
        try {
            // The first request can end between the look and the lock.
            $response = $this->find($key)?->read($key) ?? $work();
        } catch (Throwable $error) {
            $this->endWithoutResponse($key, $owner, $error);

            throw $error;
        }

        self::succeeds(fn(): bool => $this->keep($key, $response))
            ? $this->release($key, $owner)
            : $this->refuseTheOthers($key, $owner);

        return $response;
    }

    private function endWithoutResponse(IdempotencyKey $key, string $owner, Throwable $error): void
    {
        $error instanceof DatabaseError && $error->failure === Failure::CommitUnknown
            ? $this->refuseTheOthers($key, $owner)
            : $this->release($key, $owner);
    }

    /** The work is done, or can be, and nobody has its response. */
    private function refuseTheOthers(IdempotencyKey $key, string $owner): void
    {
        self::succeeds(fn(): bool => $this->locks->turnIntoValue(self::nameOf($key), $owner, self::LIFETIME));
    }

    private function release(IdempotencyKey $key, string $owner): void
    {
        self::succeeds(function () use ($key, $owner): bool {
            $this->locks->release(self::nameOf($key), $owner);

            return true;
        });
    }

    /**
     * The caller receives the end of the work, whatever Redis says.
     *
     * @param Closure(): bool $change
     */
    private static function succeeds(Closure $change): bool
    {
        try {
            return $change();
        } catch (RedisUnavailable $error) {
            Log::exception($error);

            return false;
        }
    }

    private function find(IdempotencyKey $key): ?StoredResponse
    {
        $kept = $this->redis->ask(static fn(Redis $redis): mixed => $redis->get(self::nameOf($key)));

        if (!is_string($kept)) {
            return null;
        }

        $parts = explode(' ', $kept, 2);

        return isset($parts[1]) ? new StoredResponse($parts[0], $parts[1]) : throw self::unknownResult();
    }

    /** What was the lock of the first request has no response in it. */
    private static function unknownResult(): Problem
    {
        return new Problem(
            409,
            'idempotency_result_unknown',
            'Nobody knows whether the first request was done. Look at what it changes, then use a new key.',
        );
    }

    private function keep(IdempotencyKey $key, OutgoingResponse $response): bool
    {
        $stored = StoredResponse::of($key, $response);
        $text = "{$stored->requestHash} {$stored->encrypted}";

        return $this->redis->ask(static fn(Redis $redis): bool
            => $redis->set(self::nameOf($key), $text, ['ex' => self::LIFETIME]) === true);
    }

    private static function nameOf(IdempotencyKey $key): string
    {
        return "idempotency:{$key->hash}";
    }
}

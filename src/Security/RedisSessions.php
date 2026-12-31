<?php

declare(strict_types=1);

namespace Orbel\Security;

use Closure;
use DateTimeImmutable;
use Orbel\Cache\RedisClient;
use Orbel\Cache\RedisUnavailable;
use Orbel\Observability\Log;
use Orbel\Persistence\Transaction;
use Override;
use Redis;

/**
 * A session counts only while the list of its user has it too: a key that Redis loses never opens one again (J13).
 *
 * @internal
 */
final readonly class RedisSessions implements SessionStore
{
    /**
     * A new session is always the last of the list, even when the clock went back. The list lives as long as the
     * longest of its sessions.
     */
    private const string LIST = <<<'LUA'
        local last = redis.call('ZRANGE', KEYS[1], -1, -1, 'WITHSCORES')[2]
        local place = last and math.max(tonumber(ARGV[1]), tonumber(last) + 1) or ARGV[1]
        redis.call('ZADD', KEYS[1], place, ARGV[2])
        if redis.call('TTL', KEYS[1]) < tonumber(ARGV[3]) then redis.call('EXPIRE', KEYS[1], ARGV[3]) end
        LUA;

    /** @param ?list<string> $openers null when the project asks no second proof */
    public function __construct(
        private RedisClient $redis,
        private Transaction $transaction,
        private ChosenSessionStore $chosen,
        private int $perUser,
        private ?array $openers,
    ) {}

    /** Until the list has it, the session is not open. A full Redis refuses it here, before the action ends others. */
    #[Override]
    public function add(string $tokenHash, Session $session): void
    {
        // Two servers may not have the same time, and session_store has the one of the database.
        $stored = StoredSession::opened($session, $this->transaction->currentTime());
        $seconds = $session->expiresAt->getTimestamp() - $session->requestedAt->getTimestamp();
        $list = [self::listOf($session->userId), $stored->createdAt->format('Uv'), $tokenHash, $seconds];

        $this->ask(static fn(Redis $redis): mixed
            => $redis->set(self::nameOf($tokenHash), $stored->json(), ['ex' => $seconds]));
        $this->transaction->onRollback(fn() => $this->forget($session->userId, $tokenHash));
        $this->beforeCommit(static fn(Redis $redis): mixed => $redis->eval(self::LIST, $list, 1));
        $this->transaction->afterCommit(fn() => $this->removeOldest($session->userId));
    }

    #[Override]
    public function find(string $tokenHash, DateTimeImmutable $now): ?SignedInUser
    {
        $session = $this->read($tokenHash);

        if ($session === null || !$this->isOpen($session, $now, $this->chosen->since())) {
            return null;
        }

        $list = self::listOf($session->userId);
        $isListed = $this->ask(static fn(Redis $redis): bool => $redis->zScore($list, $tokenHash) !== false);

        return $isListed ? new SignedInUser($session->userId, $session->createdAt) : null;
    }

    /** @return array<string, StoredSession> the open ones, by the hash of their token */
    public function of(string $userId, DateTimeImmutable $now): array
    {
        $since = $this->chosen->since();

        return array_filter(
            $this->listed($userId),
            fn(StoredSession $one): bool => $this->isOpen($one, $now, $since),
        );
    }

    private function isOpen(StoredSession $session, DateTimeImmutable $now, DateTimeImmutable $since): bool
    {
        return $session->expiresAt > $now && $session->createdAt >= $since && $session->isOpenedBy($this->openers);
    }

    #[Override]
    public function openOf(string $userId, DateTimeImmutable $now): array
    {
        return array_map(strval(...), array_keys($this->of($userId, $now)));
    }

    #[Override]
    public function remove(string $tokenHash): void
    {
        $session = $this->read($tokenHash);

        if ($session !== null) {
            $this->removeFrom($session->userId, $tokenHash);
        }
    }

    #[Override]
    public function removeOne(string $userId, SessionId $id): bool
    {
        $isIt = static fn(StoredSession $one): bool => $one->id->value === $id->value;
        $tokenHash = array_find_key($this->listed($userId), $isIt);

        if ($tokenHash !== null) {
            $this->removeFrom($userId, $tokenHash);
        }

        return $tokenHash !== null;
    }

    #[Override]
    public function removeAll(string $userId): void
    {
        $this->beforeCommit(static function (Redis $redis) use ($userId): void {
            $names = array_map(self::nameOf(...), self::hashes($redis, $userId));
            $redis->del(self::listOf($userId), ...$names);
        });
    }

    private function removeOldest(string $userId): void
    {
        $hashes = $this->ask(static fn(Redis $redis): array => self::hashes($redis, $userId));
        $tooMany = array_slice($hashes, 0, max(0, count($hashes) - $this->perUser));

        if ($tooMany !== []) {
            $this->removeFrom($userId, ...$tooMany);
        }
    }

    /** The caller receives the error of the action, not the one of Redis. */
    private function forget(string $userId, string $tokenHash): void
    {
        try {
            $this->removeFrom($userId, $tokenHash);
        } catch (SessionsUnavailable $error) {
            Log::exception($error);
        }
    }

    private function removeFrom(string $userId, string ...$tokenHashes): void
    {
        $this->ask(static function (Redis $redis) use ($userId, $tokenHashes): void {
            $redis->zRem(self::listOf($userId), ...$tokenHashes);
            $redis->del(array_map(self::nameOf(...), $tokenHashes));
        });
    }

    private function read(string $tokenHash): ?StoredSession
    {
        $json = $this->ask(static fn(Redis $redis): mixed => $redis->get(self::nameOf($tokenHash)));

        return is_string($json) ? StoredSession::read($json) : null;
    }

    /** @return array<string, StoredSession> by the hash of their token, SESSIONS_PER_USER at most */
    private function listed(string $userId): array
    {
        $hashes = $this->ask(static fn(Redis $redis): array => self::hashes($redis, $userId));

        if ($hashes === []) {
            return [];
        }

        $names = array_map(self::nameOf(...), $hashes);
        $texts = $this->ask(static fn(Redis $redis): array => (array) $redis->mget($names));

        return array_map(StoredSession::read(...), array_filter(array_combine($hashes, $texts), is_string(...)));
    }

    /** @return list<string> of the tokens of this user, the oldest session first */
    private static function hashes(Redis $redis, string $userId): array
    {
        return array_values(array_filter((array) $redis->zRange(self::listOf($userId), 0, -1), is_string(...)));
    }

    /** @param Closure(Redis): mixed $change what a failure of the action must not do */
    private function beforeCommit(Closure $change): void
    {
        $this->transaction->beforeCommit(function () use ($change): void {
            $this->ask($change);
        });
    }

    /**
     * @template T
     * @param Closure(Redis): T $question
     * @return T
     */
    private function ask(Closure $question): mixed
    {
        try {
            return $this->redis->ask($question);
        } catch (RedisUnavailable $error) {
            throw new SessionsUnavailable('Redis keeps the sessions, and does not answer.', previous: $error);
        }
    }

    private static function nameOf(string $tokenHash): string
    {
        return "session:{$tokenHash}";
    }

    private static function listOf(string $userId): string
    {
        return "sessions-of:{$userId}";
    }
}

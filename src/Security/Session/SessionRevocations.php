<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use DateTimeImmutable;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\WrongCredentials;
use Psr\Clock\ClockInterface;

/**
 * When the sessions of each user were last ended: a sign in that began before can have read the old password.
 *
 * @internal
 */
final class SessionRevocations
{
    /** Longer than the longest request, so the transaction that revokes has ended. */
    private const string UNFINISHED = '+11 minutes';

    private const int MEASURES = 5;

    /** @var array<string, ?DateTimeImmutable> by user, the time that the open transaction replaced */
    private array $replaced = [];

    public function __construct(private readonly Transaction $transaction, private readonly ClockInterface $clock) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('session_revocations', 'user_id', 'revoked_at', '1 day');
    }

    /**
     * Its exact time is only known once it is stored. Until then, the time is ahead, so nobody signs in. It stays
     * ahead when the program is killed there, or when the database fails.
     */
    public function add(string $userId): void
    {
        $this->lock($userId);
        $now = $this->transaction->currentTime();

        if (!array_key_exists($userId, $this->replaced)) {
            $this->replaced[$userId] = $this->stored($userId);
            $this->transaction->onRollback(fn() => $this->forget($userId));
            $this->transaction->afterCommit(fn() => $this->finish($userId));
        }

        $this->store($userId, $now->modify(self::UNFINISHED));
    }

    /** No other sign in and no other revocation of this user goes on until the transaction ends. */
    public function refuseEarlierRequest(string $userId, DateTimeImmutable $asked): void
    {
        $this->lock($userId);
        // An action can end all the sessions, then open one.
        $revoked = array_key_exists($userId, $this->replaced) ? $this->replaced[$userId] : $this->stored($userId);

        if ($revoked === null) {
            return;
        }

        match (true) {
            $revoked > $this->transaction->currentTime() => throw new RevocationUnfinished(),
            // The database cut the last microseconds.
            !$this->beganAfter($revoked->modify('+1 millisecond'), $asked) => throw new WrongCredentials(),
            default => null,
        };
    }

    /** A busy system can stop the program between the two clocks, and make the request look older than it is. */
    private function beganAfter(DateTimeImmutable $time, DateTimeImmutable $asked): bool
    {
        return array_any(range(1, self::MEASURES), fn(): bool => $this->earliestStart($asked) >= $time);
    }

    /** The servers may not have the same time, so the clock of this one only measures how long the request took. */
    private function earliestStart(DateTimeImmutable $asked): DateTimeImmutable
    {
        // First: a stop between the two clocks then only makes the request look older.
        $now = $this->transaction->currentTime();

        return $now->sub($asked->diff($this->clock->now()));
    }

    private function finish(string $userId): void
    {
        $this->forget($userId);
        $this->transaction->run(function () use ($userId): void {
            // Without it, this time could be older than a revocation that ends while this one waits.
            $this->lock($userId);
            $this->store($userId, $this->transaction->currentTime());
        });

        // Both times lose up to one millisecond, and the next request of this user begins after this one.
        usleep(3_000);
    }

    private function forget(string $userId): void
    {
        unset($this->replaced[$userId]);
    }

    private function store(string $userId, DateTimeImmutable $time): void
    {
        $change = 'UPDATE session_revocations SET revoked_at = ? WHERE user_id = ?';

        // Another transaction can take the old line away while this one waits for it.
        if ($this->transaction->execute($change, $time, $userId) > 0) {
            return;
        }

        $add = 'INSERT INTO session_revocations (user_id, revoked_at) VALUES (?, ?)';
        $this->transaction->execute($add, $userId, $time);
    }

    private function stored(string $userId): ?DateTimeImmutable
    {
        $find = 'SELECT revoked_at FROM session_revocations WHERE user_id = ?';
        $rows = $this->transaction->rows(Statement::of($find, [$userId]));

        return $rows === [] ? null : $rows[0]->time('revoked_at');
    }

    private function lock(string $userId): void
    {
        $this->transaction->lock("sessions {$userId}");
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement;
use Orbel\Persistence\Transaction;

/** @internal */
final readonly class SqlSessions
{
    private const string ADD = 'INSERT INTO user_sessions '
        . '(token_hash, id, user_id, method, device_name, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)';

    private const string HOLDER = 'SELECT user_id FROM user_sessions WHERE token_hash = ? AND expires_at > ?';

    private const string FIRST_TOO_MANY = 'SELECT id, created_at FROM user_sessions WHERE user_id = ? '
        . 'ORDER BY created_at DESC, id DESC LIMIT 1 OFFSET ?';

    private const string REMOVE_FROM = 'DELETE FROM user_sessions WHERE user_id = ? '
        . 'AND (created_at < ? OR (created_at = ? AND id <= ?))';

    /** @param Source $reads for a request that is not in a transaction yet */
    public function __construct(private Transaction $transaction, private Source $reads, private int $perUser) {}

    /** It also ends the oldest one of a user who has too many. */
    public function add(string $tokenHash, Session $session): void
    {
        $this->transaction->execute(
            self::ADD,
            $tokenHash,
            SessionId::new(),
            $session->userId,
            $session->method,
            $session->deviceName === '' ? null : $session->deviceName,
            $session->createdAt,
            $session->expiresAt,
        );
        $this->removeOldest($session->userId);
        new OldRows('user_sessions', 'token_hash', 'expires_at')->removeBatch($this->transaction, $session->createdAt);
    }

    /** @return string the identifier of the user, empty when this session is over */
    public function userId(string $tokenHash, DateTimeImmutable $now): string
    {
        $rows = $this->reads->rows(Statement::of(self::HOLDER, [$tokenHash, $now]));

        return $rows === [] ? '' : $rows[0]->text('user_id');
    }

    public function remove(string $tokenHash): void
    {
        $this->transaction->execute('DELETE FROM user_sessions WHERE token_hash = ?', $tokenHash);
    }

    /** @return bool whether this user has it */
    public function removeOne(string $userId, SessionId $id): bool
    {
        return $this->transaction->execute('DELETE FROM user_sessions WHERE id = ? AND user_id = ?', $id, $userId) > 0;
    }

    public function removeAll(string $userId): void
    {
        $this->transaction->execute('DELETE FROM user_sessions WHERE user_id = ?', $userId);
    }

    private function removeOldest(string $userId): void
    {
        $statement = Statement::of(self::FIRST_TOO_MANY, [$userId, $this->perUser]);

        foreach ($this->transaction->rows($statement) as $row) {
            [$time, $id] = [$row->time('created_at'), $row->text('id')];
            $this->transaction->execute(self::REMOVE_FROM, $userId, $time, $time, $id);
        }
    }
}

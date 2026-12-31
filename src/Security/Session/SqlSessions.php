<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use DateTimeImmutable;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Override;

/** @internal */
final readonly class SqlSessions implements SessionStore
{
    /** The sessions opened before they moved here, or before the second proof was asked, are over (J12, J45). */
    public const string IS_OPEN = 'expires_at > ? '
        . "AND created_at >= (SELECT since FROM session_store WHERE name = 'database') [AND opened_by IN (?)]";

    private const string ADD = 'INSERT INTO user_sessions '
        . '(token_hash, id, user_id, method, opened_by, device_name, created_at, expires_at) '
        . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?)';

    private const string HOLDER = 'SELECT user_id, created_at, method FROM user_sessions '
        . 'WHERE token_hash = ? AND ' . self::IS_OPEN;

    private const string FIRST_TOO_MANY = 'SELECT id, created_at FROM user_sessions WHERE user_id = ? AND id <> ? '
        . 'ORDER BY created_at DESC, id DESC LIMIT 1 OFFSET ?';

    private const string REMOVE_FROM = 'DELETE FROM user_sessions WHERE user_id = ? AND id <> ? '
        . 'AND (created_at < ? OR (created_at = ? AND id <= ?))';

    /**
     * @param Source $reads for a request that is not in a transaction yet
     * @param ?list<string> $openers null when the project asks no second proof
     */
    public function __construct(
        private Transaction $transaction,
        private Source $reads,
        private int $perUser,
        private ?array $openers,
    ) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('user_sessions', 'token_hash', 'expires_at');
    }

    #[Override]
    public function add(string $tokenHash, Session $session): void
    {
        $id = SessionId::new();
        $this->transaction->execute(
            self::ADD,
            $tokenHash,
            $id,
            $session->userId,
            $session->proof->method,
            $session->proof->openedBy,
            $session->deviceName === '' ? null : $session->deviceName,
            // Two servers may not have the same time, and session_store has the one of the database.
            $this->transaction->currentTime(),
            $session->expiresAt,
        );
        $this->removeOldest($session->userId, $id);
    }

    #[Override]
    public function find(string $tokenHash, DateTimeImmutable $now): ?SignedInUser
    {
        $rows = $this->reads->rows(Statement::of(self::HOLDER, [$tokenHash, $now, $this->openers]));

        return $rows === [] ? null : new SignedInUser(
            $rows[0]->text('user_id'),
            $rows[0]->time('created_at'),
            $rows[0]->text('method'),
        );
    }

    #[Override]
    public function openOf(string $userId, DateTimeImmutable $now): array
    {
        $open = 'SELECT token_hash FROM user_sessions WHERE user_id = ? AND ' . self::IS_OPEN;
        $rows = $this->reads->rows(Statement::of($open, [$userId, $now, $this->openers]));

        return array_map(static fn(Row $row): string => $row->text('token_hash'), $rows);
    }

    #[Override]
    public function remove(string $tokenHash): void
    {
        $this->transaction->execute('DELETE FROM user_sessions WHERE token_hash = ?', $tokenHash);
    }

    #[Override]
    public function removeOne(string $userId, SessionId $id): bool
    {
        return $this->transaction->execute('DELETE FROM user_sessions WHERE id = ? AND user_id = ?', $id, $userId) > 0;
    }

    #[Override]
    public function removeAll(string $userId): void
    {
        $this->transaction->execute('DELETE FROM user_sessions WHERE user_id = ?', $userId);
    }

    /** @param SessionId $new it stays, even when another one has the same time */
    private function removeOldest(string $userId, SessionId $new): void
    {
        $statement = Statement::of(self::FIRST_TOO_MANY, [$userId, $new, $this->perUser - 1]);

        foreach ($this->transaction->rows($statement) as $row) {
            [$time, $id] = [$row->time('created_at'), $row->text('id')];
            $this->transaction->execute(self::REMOVE_FROM, $userId, $new, $time, $time, $id);
        }
    }
}

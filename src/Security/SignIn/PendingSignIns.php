<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use DateTimeImmutable;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\Session\BearerToken;
use Orbel\Security\SessionStart;

/**
 * The sign ins that wait for their second proof (J31).
 *
 * @internal
 */
final readonly class PendingSignIns
{
    private const int TRIES = 5;

    private const string ADD = 'INSERT INTO pending_sign_ins '
        . '(token_hash, user_id, method, device_name, new_password_hash, tries, expires_at) '
        . 'VALUES (?, ?, ?, ?, ?, 0, ?)';

    private const string FIND = 'SELECT user_id, method, device_name, new_password_hash FROM pending_sign_ins '
        . 'WHERE token_hash = ? AND expires_at > ?';

    private const string COUNT = 'UPDATE pending_sign_ins SET tries = tries + 1 '
        . 'WHERE token_hash = ? AND expires_at > ? AND tries < ' . self::TRIES;

    public function __construct(private Transaction $transaction) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('pending_sign_ins', 'token_hash', 'expires_at');
    }

    /** @return string its token */
    public function add(PendingSignIn $signIn, DateTimeImmutable $end): string
    {
        $token = BearerToken::random();
        $start = $signIn->start;
        $this->transaction->execute(
            self::ADD,
            $token->hash,
            $start->userId,
            $signIn->method,
            $start->deviceName === '' ? null : $start->deviceName,
            $start->newPasswordHash,
            $end,
        );

        return $token->value;
    }

    public function find(string $token, DateTimeImmutable $now): PendingSignIn
    {
        $rows = $this->transaction->rows(Statement::of(self::FIND, [hash('sha256', $token), $now]));
        $row = $rows[0] ?? throw SecondProofRefusal::SignInExpired->error();
        $start = new SessionStart(
            $row->text('user_id'),
            $row->isEmpty('device_name') ? '' : $row->text('device_name'),
            $row->isEmpty('new_password_hash') ? null : $row->text('new_password_hash'),
        );

        return new PendingSignIn($start, $row->text('method'));
    }

    /** Before the code is read, so a hundred tries at the same time count as a hundred. */
    public function countTry(string $token, DateTimeImmutable $now): PendingSignIn
    {
        return $this->transaction->run(function () use ($token, $now): PendingSignIn {
            $this->refuseUnless($this->transaction->execute(self::COUNT, hash('sha256', $token), $now) === 1);

            return $this->find($token, $now);
        });
    }

    /** It serves once: nothing opens when something else ended it. */
    public function finish(string $token): void
    {
        $remove = 'DELETE FROM pending_sign_ins WHERE token_hash = ?';
        $this->refuseUnless($this->transaction->execute($remove, hash('sha256', $token)) === 1);
    }

    public function removeAll(string $userId): void
    {
        $this->transaction->execute('DELETE FROM pending_sign_ins WHERE user_id = ?', $userId);
    }

    private function refuseUnless(bool $isWaiting): void
    {
        if (!$isWaiting) {
            throw SecondProofRefusal::SignInExpired->error();
        }
    }
}

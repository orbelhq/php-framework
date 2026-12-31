<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use DateTimeImmutable;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;

/**
 * Who signed in already, and how: a mailbox or a phone number alone never adds a second proof (J43).
 *
 * @internal
 */
final readonly class MfaEnrollments
{
    private const string FIND = 'SELECT signed_in_at, is_password_by_email, code_hash, code_expires_at '
        . 'FROM mfa_enrollments WHERE user_id = ?';

    private const string ADD = 'INSERT INTO mfa_enrollments (user_id, is_password_by_email) VALUES (?, ?)';

    private const string NOTE_SIGN_IN = 'UPDATE mfa_enrollments SET signed_in_at = ? WHERE user_id = ?';

    private const string NOTE_PASSWORD = 'UPDATE mfa_enrollments SET is_password_by_email = ? '
        . 'WHERE user_id = ? AND signed_in_at IS NOT NULL';

    private const string OPEN = 'UPDATE mfa_enrollments SET code_hash = ?, code_expires_at = ? WHERE user_id = ?';

    private const string CLOSE = 'UPDATE mfa_enrollments SET code_hash = NULL, code_expires_at = NULL '
        . 'WHERE user_id = ? AND code_hash IS NOT NULL';

    private const int BYTES_OF_A_CODE = 8;

    public function __construct(private Transaction $transaction) {}

    /** Kept without the MFA too: the project can ask for it later. */
    public function noteSignIn(string $userId, DateTimeImmutable $now): void
    {
        if ($this->find($userId)?->isEmpty('signed_in_at') !== false) {
            $this->add($userId);
            $this->transaction->execute(self::NOTE_SIGN_IN, $now, $userId);
        }
    }

    /** The first password of an invited user counts as its own. */
    public function notePasswordByEmail(string $userId): void
    {
        $this->transaction->execute(self::NOTE_PASSWORD, true, $userId);
    }

    /** @return string the code that the team tells this user, for one day. Nothing else then adds a second proof */
    public function openForOneDay(string $userId, DateTimeImmutable $now): string
    {
        $code = implode('-', str_split(bin2hex(random_bytes(self::BYTES_OF_A_CODE)), 4));
        $this->add($userId);
        $this->transaction->execute(self::OPEN, self::hash($code), $now->modify('+1 day'), $userId);

        return $code;
    }

    /** The code of the team served: the next time, the team gives another one. */
    public function close(string $userId): void
    {
        $this->transaction->execute(self::CLOSE, $userId);
    }

    /** For a user whom the project erases. */
    public function remove(string $userId): void
    {
        $this->transaction->execute('DELETE FROM mfa_enrollments WHERE user_id = ?', $userId);
    }

    public function access(PendingSignIn $signIn, DateTimeImmutable $now): EnrollmentAccess
    {
        $user = $this->find($signIn->start->userId);

        if ($user !== null && !$user->isEmpty('code_hash')) {
            return $user->time('code_expires_at') > $now ? EnrollmentAccess::WithCode : EnrollmentAccess::Refused;
        }

        $hasNoPasswordOfItsOwn = $user !== null
            && !$user->isEmpty('signed_in_at')
            && ($signIn->method !== SignInMethod::PASSWORD || $user->boolean('is_password_by_email'));

        return $hasNoPasswordOfItsOwn ? EnrollmentAccess::Refused : EnrollmentAccess::Allowed;
    }

    public function check(PendingSignIn $signIn, string $code, DateTimeImmutable $now): void
    {
        $access = $this->access($signIn, $now);

        if ($access === EnrollmentAccess::Refused) {
            throw SecondProofRefusal::EnrollmentRefused->error();
        }

        if ($access === EnrollmentAccess::WithCode && !$this->isCodeOf($signIn->start->userId, $code)) {
            throw SecondProofRefusal::WrongEnrollmentCode->error();
        }
    }

    private function isCodeOf(string $userId, string $code): bool
    {
        return hash_equals((string) $this->find($userId)?->text('code_hash'), self::hash($code));
    }

    private function find(string $userId): ?Row
    {
        return $this->transaction->rows(Statement::of(self::FIND, [$userId]))[0] ?? null;
    }

    private function add(string $userId): void
    {
        $this->transaction->insertOrIgnore(self::ADD, $userId, false);
    }

    /** As the user types it: the case and the hyphens do not count. */
    private static function hash(string $code): string
    {
        return hash('sha256', (string) preg_replace('/[^0-9a-f]/', '', strtolower($code)));
    }
}

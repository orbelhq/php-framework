<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\Limits\Limit;
use Orbel\Security\Limits\SqlCounter;
use Orbel\Security\Limits\TooManyRequests;
use Orbel\Security\NextStep;
use Orbel\Security\Session\SessionLog;

/**
 * What stands between a first proof and its session (J31).
 *
 * @internal
 */
final readonly class SecondProofs
{
    private const string TIME = '+10 minutes';

    private const string TRIES = '20 per hour';

    private PendingSignIns $pending;

    private Limit $limit;

    public function __construct(
        private Transaction $transaction,
        public Mfa $mfa,
        private MfaEnrollments $enrollments,
    ) {
        $this->pending = new PendingSignIns($transaction);
        $this->limit = Limit::read(self::TRIES, ['user']);
    }

    /** Inside of the transaction that checked the first proof. */
    public function ask(PendingSignIn $signIn, DateTimeImmutable $now): NextStep
    {
        $isReady = $this->mfa->step->isReady($signIn->start->userId);
        $needsCode = !$isReady && $this->enrollments->access($signIn, $now) === EnrollmentAccess::WithCode;
        $end = $now->modify(self::TIME);

        return new NextStep(
            $isReady ? NextStep::TOTP : NextStep::ENROLLMENT,
            $this->pending->add($signIn, $end),
            $end,
            $needsCode,
        );
    }

    /**
     * Outside of a transaction: a try counts even when its code is wrong.
     *
     * @throws SecondProofRefused when this sign in is over
     * @throws TooManyRequests whatever the number of sign ins of this user
     */
    public function countTry(string $token, DateTimeImmutable $now): PendingSignIn
    {
        $signIn = $this->pending->countTry($token, $now);
        $account = hash('sha256', "second proof {$signIn->start->userId}");
        $quota = new SqlCounter($this->transaction)->count($this->limit, $account, $now);

        return $quota->isExceeded()
            ? throw new TooManyRequests('Too many codes on this account. Wait, then try again.', $quota->secondsLeft)
            : $signIn;
    }

    /** Inside of the transaction that opens the session. */
    public function check(Caller $caller, PendingSignIn $signIn, FinishSignInInput $input): void
    {
        $userId = $signIn->start->userId;
        $this->pending->finish($input->mfaToken);

        if (!$this->mfa->step->accepts($userId, $input->code)) {
            SessionLog::refused($userId, $caller);

            throw SecondProofRefusal::WrongCode->error();
        }

        $this->enrollments->close($userId);
    }

    /** @return string the user, who adds its first second proof now */
    public function userWhoEnrolls(string $token, string $code, DateTimeImmutable $now): string
    {
        $signIn = $this->pending->find($token, $now);
        $this->enrollments->check($signIn, $code, $now);

        return $signIn->start->userId;
    }

    /** A new password or a suspension also ends the sign ins that wait (J32). */
    public function endAll(string $userId): void
    {
        $this->pending->removeAll($userId);
    }
}

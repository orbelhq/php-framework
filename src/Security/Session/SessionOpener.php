<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use LogicException;
use Orbel\Application\Caller;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\NewSession;
use Orbel\Security\SessionStart;
use Orbel\Security\SignIn\MfaEnrollments;
use Orbel\Security\SignIn\NewPasswords;
use Orbel\Security\SignIn\Proof;
use Orbel\Security\WrongCredentials;

/**
 * The only place that opens a session, whatever the way to sign in (J17).
 *
 * @internal
 */
final readonly class SessionOpener
{
    /** @param ?NewPasswords $newPasswords null when the project does not say where its users are */
    public function __construct(
        private Transaction $transaction,
        private SessionStore $stored,
        private SessionRevocations $revocations,
        private ChosenSessionStore $store,
        private MfaEnrollments $enrollments,
        private int $days,
        private ?NewPasswords $newPasswords,
    ) {}

    /** @throws WrongCredentials when the sessions of this user were ended during this request */
    public function refuseEarlierRequest(string $userId, Caller $caller): void
    {
        $this->store->refuseChangeOnce();
        $this->revocations->refuseEarlierRequest($userId, $caller->now);
    }

    /** After `refuseEarlierRequest()`, in the same transaction. */
    public function open(Caller $caller, SessionStart $start, Proof $proof): NewSession
    {
        $this->changePassword($start, $caller);
        $this->enrollments->noteSignIn($start->userId, $caller->now);
        $token = BearerToken::random();
        $end = $caller->now->modify("+{$this->days} days");
        $session = new Session($start->userId, $proof, $start->deviceName, $caller->now, $end);
        $this->stored->add($token->hash, $session);
        $this->transaction->afterCommit(static fn() => SessionLog::opened($start->userId, $caller));

        return new NewSession($token->value, $end);
    }

    private function changePassword(SessionStart $start, Caller $caller): void
    {
        if ($start->newPasswordHash === null) {
            return;
        }

        if ($this->newPasswords === null) {
            throw new LogicException(
                'The core does not know where to save the new password. Write a class that implements UserProvider, '
                . 'in the Infrastructure of the domain of the users (J39).',
            );
        }

        $this->newPasswords->save($start->userId, $start->newPasswordHash);
        $this->transaction->afterCommit(static fn() => SessionLog::passwordChanged($start->userId, $caller));
    }
}

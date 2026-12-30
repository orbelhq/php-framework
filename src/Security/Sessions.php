<?php

declare(strict_types=1);

namespace Orbel\Security;

use LogicException;
use Orbel\Application\Caller;
use Orbel\Observability\Log;
use Orbel\Persistence\Transaction;

final readonly class Sessions
{
    /** @internal */
    public function __construct(
        private Transaction $transaction,
        private SessionStore $stored,
        private SessionRevocations $revocations,
        private ChosenSessionStore $store,
        private int $days,
        private string $method,
        private ?UserProvider $users,
    ) {}

    /**
     * Call it once the action knows who this user is. A new password is saved with the session, or not at all.
     *
     * @throws WrongCredentials when `endAll()` ended the sessions of this user during this request
     */
    public function start(Caller $caller, SessionStart $start): NewSession
    {
        $this->refuseAnotherAction();
        $userId = $start->userId;
        $this->store->refuseChangeOnce();
        $this->revocations->refuseEarlierRequest($userId, $caller->now);

        $this->changePassword($start);
        $token = BearerToken::random();
        $end = $caller->now->modify("+{$this->days} days");
        $this->stored->add($token->hash, new Session($userId, $this->method, $start->deviceName, $caller->now, $end));

        $fields = ['user.id' => $userId, 'client.address' => $caller->address];
        $this->transaction->afterCommit(static function () use ($fields): void {
            Log::info('authn_login_success', 'A user signed in', $fields);
            Log::info('authn_token_created', 'A session was opened', $fields);
        });

        return new NewSession($token->value, $end);
    }

    /** Such as after a new password. The transaction of the action also ends the sessions that open at this moment. */
    public function endAll(string $userId): void
    {
        $this->revocations->add($userId);
        $this->stored->removeAll($userId);
        $this->transaction->afterCommit(static function () use ($userId): void {
            Log::info('authn_token_revoked', 'The sessions of a user were ended', ['user.id' => $userId]);
        });
    }

    private function refuseAnotherAction(): void
    {
        if ($this->method === '') {
            throw new LogicException('An action that opens a session is named ' . SignInMethod::NAMES . ' (J15).');
        }
    }

    private function changePassword(SessionStart $start): void
    {
        if ($start->newPasswordHash === null) {
            return;
        }

        if ($this->users === null) {
            throw new LogicException(
                'The core does not know where to save the new password. Write a class that implements UserProvider, '
                . 'in the Infrastructure of the domain of the users (J39).',
            );
        }

        $this->users->changePassword($start->userId, $start->newPasswordHash);
    }
}

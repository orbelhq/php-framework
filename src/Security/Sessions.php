<?php

declare(strict_types=1);

namespace Orbel\Security;

use LogicException;
use Orbel\Application\Caller;
use Orbel\Security\Session\OpenAccess;
use Orbel\Security\Session\SessionOpener;
use Orbel\Security\SignIn\PendingSignIn;
use Orbel\Security\SignIn\Proof;
use Orbel\Security\SignIn\SecondProofs;
use Orbel\Security\SignIn\SignInMethod;

final readonly class Sessions
{
    /**
     * @internal
     * @param string $action the one that receives them: the core trusts nothing else to say who opens a session (J31)
     * @param ?SecondProofs $secondProofs null when the project asks no second proof
     */
    public function __construct(
        private SessionOpener $opener,
        private OpenAccess $access,
        private ?SecondProofs $secondProofs,
        private string $action,
    ) {}

    /**
     * Call it once the action knows who this user is. A new password is saved with the session, or not at all. When
     * the project asks a second proof, the session opens after it.
     *
     * @throws WrongCredentials when `endAll()` ended the sessions of this user during this request
     */
    public function start(Caller $caller, SessionStart $start): NewSession|NextStep
    {
        $method = $this->method();
        $this->opener->refuseEarlierRequest($start->userId, $caller);

        if ($this->secondProofs?->mfa->isAskedAfter($this->action) === true) {
            return $this->secondProofs->ask(new PendingSignIn($start, $method), $caller->now);
        }

        return $this->opener->open(
            $caller,
            $start,
            new Proof($method, $this->secondProofs === null ? null : $this->action),
        );
    }

    /**
     * Before a change that only the holder of an open session can ask, in the transaction that makes it.
     *
     * @internal
     * @throws WrongCredentials when `endAll()` ended the sessions of this user during this request
     */
    public function refuseEarlierRequest(Caller $caller): void
    {
        $this->opener->refuseEarlierRequest($caller->id, $caller);
    }

    /** Such as after a new password. The transaction of the action also ends the sessions that open at this moment. */
    public function endAll(string $userId): void
    {
        $this->access->endAll($userId);
    }

    /**
     * Also what a thief may have added to come back, such as a passkey (J32).
     *
     * @internal
     */
    public function endAllForNewPassword(string $userId): void
    {
        $this->access->endAllForNewPassword($userId);
    }

    private function method(): string
    {
        $method = SignInMethod::of($this->action);

        if ($method === '') {
            throw new LogicException('An action that opens a session is named ' . SignInMethod::NAMES . ' (J15).');
        }

        return $method;
    }
}

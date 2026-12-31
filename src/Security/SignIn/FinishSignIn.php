<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use Orbel\Application\Caller;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\NewSession;
use Orbel\Security\Session\SessionOpener;
use Orbel\Security\WrongCredentials;

/**
 * Opens the session of a user who gives the second proof (J31).
 *
 * @internal
 */
final readonly class FinishSignIn
{
    public function __construct(
        private Transaction $transaction,
        private SecondProofs $secondProofs,
        private SessionOpener $opener,
    ) {}

    public function run(Caller $caller, FinishSignInInput $input): NewSession
    {
        $signIn = $this->secondProofs->countTry($input->mfaToken, $caller->now);
        $proof = new Proof(SignInMethod::withSecondProof($signIn->method), Mfa::SECOND_PROOF);

        return $this->transaction->run(function () use ($caller, $input, $signIn, $proof): NewSession {
            $this->refuseEarlierRequest($caller, $signIn);
            $this->secondProofs->check($caller, $signIn, $input);

            return $this->opener->open($caller, $signIn->start, $proof);
        });
    }

    private function refuseEarlierRequest(Caller $caller, PendingSignIn $signIn): void
    {
        try {
            $this->opener->refuseEarlierRequest($signIn->start->userId, $caller);
        } catch (WrongCredentials) {
            throw SecondProofRefusal::SignInExpired->error();
        }
    }
}

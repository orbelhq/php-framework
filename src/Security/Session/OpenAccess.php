<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Observability\Log;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\AccountPart;
use Orbel\Security\AccountParts;
use Orbel\Security\SignIn\SecondProofs;

/**
 * All that lets a user in without a new sign in: the sessions, the sign ins that wait, and what goes with them (J32).
 *
 * @internal
 */
final readonly class OpenAccess
{
    /** @param ?SecondProofs $secondProofs null when the project asks no second proof */
    public function __construct(
        private Transaction $transaction,
        private SessionStore $stored,
        private SessionRevocations $revocations,
        private ?SecondProofs $secondProofs,
        private AccountParts $parts,
    ) {}

    public function endAll(string $userId): void
    {
        $this->revocations->add($userId);
        $this->stored->removeAll($userId);
        $this->secondProofs?->endAll($userId);
        self::revoke($this->parts->endedWithSessions, $userId);

        $this->transaction->afterCommit(static function () use ($userId): void {
            Log::info('authn_token_revoked', 'The sessions of a user were ended', ['user.id' => $userId]);
        });
    }

    public function endAllForNewPassword(string $userId): void
    {
        $this->endAll($userId);
        self::revoke($this->parts->endedByNewPassword, $userId);
    }

    /** @param list<AccountPart> $parts */
    private static function revoke(array $parts, string $userId): void
    {
        foreach ($parts as $part) {
            $part->revokeAll($userId);
        }
    }
}

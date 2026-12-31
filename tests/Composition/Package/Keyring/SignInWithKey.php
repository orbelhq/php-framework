<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Application\Caller;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\Sessions;
use Orbel\Security\SessionStart;
use Orbel\Security\UserProvider;
use Orbel\Security\WrongCredentials;

final readonly class SignInWithKey
{
    /** @param list<string> $doors */
    public function __construct(
        private Transaction $transaction,
        private Sessions $sessions,
        private ?UserProvider $users,
        private array $doors,
    ) {}

    public function run(Caller $caller, SignInWithKeyInput $input): NewSession|NextStep
    {
        $sql = 'SELECT user_id FROM door_keys WHERE code = ?';
        $owner = $this->transaction->rows(Statement::of($sql, [$input->code]))[0] ?? null;

        if ($owner === null || !in_array($input->door, $this->doors, true)) {
            throw new WrongCredentials();
        }

        $userId = $owner->text('user_id');
        $this->users?->checkCanSignIn($userId);

        return $this->sessions->start($caller, new SessionStart($userId, newPasswordHash: $input->newPassword));
    }
}

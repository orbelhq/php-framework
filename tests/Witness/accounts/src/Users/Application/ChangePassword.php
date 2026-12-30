<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\Errors\PasswordUnchanged;
use Accounts\Users\Domain\Errors\WrongPassword;
use Accounts\Users\Domain\UserId;
use Accounts\Users\Domain\UserRepository;
use Orbel\Application\Caller;
use Orbel\Security\Password;
use Orbel\Security\Sessions;

final readonly class ChangePassword
{
    public function __construct(private UserRepository $users, private Sessions $sessions) {}

    public function run(Caller $caller, ChangePasswordInput $input): void
    {
        $user = $this->users->get(new UserId($caller->id));
        WrongPassword::when(!Password::verify($input->currentPassword, $user->passwordHash));
        $user->changePassword(Password::hash($input->newPassword));
        $this->users->save($user);
        $this->sessions->endAll($user->id->value);
        PasswordUnchanged::when($input->newPassword === $input->currentPassword);
    }
}

<?php

declare(strict_types=1);

namespace PlainPayments\Users\Application;

use Orbel\Application\Caller;
use PlainPayments\Users\Domain\UserId;
use PlainPayments\Users\Domain\UserRepository;

final readonly class ChangeRole
{
    public function __construct(private UserRepository $users) {}

    public function run(Caller $caller, UserId $userId, RoleInput $input): void
    {
        $user = $this->users->get($userId);
        $user->changeRole($input->role);
        $this->users->save($user);
    }
}

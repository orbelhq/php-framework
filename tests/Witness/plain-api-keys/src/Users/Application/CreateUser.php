<?php

declare(strict_types=1);

namespace PlainPayments\Users\Application;

use Orbel\Application\Caller;
use PlainPayments\Users\Domain\User;
use PlainPayments\Users\Domain\UserId;
use PlainPayments\Users\Domain\UserRepository;

final readonly class CreateUser
{
    public function __construct(private UserRepository $users) {}

    public function run(Caller $caller, RoleInput $input): UserView
    {
        $user = new User(UserId::new(), $input->role);
        $this->users->save($user);

        return new UserView($user->id);
    }
}

<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\User;
use Accounts\Users\Domain\UserId;
use Accounts\Users\Domain\UserRepository;
use Orbel\Application\Caller;
use Orbel\Security\Password;

final readonly class CreateUser
{
    public function __construct(private UserRepository $users) {}

    public function run(Caller $caller, CreateUserInput $input): UserView
    {
        $user = new User(UserId::new(), $input->email, Password::hash($input->password), $input->role);
        $this->users->save($user);

        return new UserView($user->id);
    }
}

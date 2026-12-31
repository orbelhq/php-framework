<?php

declare(strict_types=1);

namespace Payments\Users\Application;

use Orbel\Application\Caller;
use Payments\Users\Domain\User;
use Payments\Users\Domain\UserId;
use Payments\Users\Domain\UserRepository;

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

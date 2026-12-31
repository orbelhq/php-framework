<?php

declare(strict_types=1);

namespace App\Users\Application;

use App\Users\Domain\User;
use App\Users\Domain\UserId;
use App\Users\Domain\UserRepository;
use Orbel\Application\Caller;

final readonly class CreateUser
{
    public function __construct(private UserRepository $users) {}

    public function run(Caller $caller, CreateUserInput $input): UserView
    {
        $user = User::create(UserId::new(), $input->email, $input->role);
        $this->users->save($user);

        return UserView::of($user);
    }
}

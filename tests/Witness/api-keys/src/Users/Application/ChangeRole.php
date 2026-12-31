<?php

declare(strict_types=1);

namespace Payments\Users\Application;

use Orbel\Application\Caller;
use Payments\Users\Domain\UserId;
use Payments\Users\Domain\UserRepository;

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

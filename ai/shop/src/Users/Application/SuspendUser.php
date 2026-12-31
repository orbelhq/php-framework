<?php

declare(strict_types=1);

namespace App\Users\Application;

use App\Users\Domain\UserId;
use App\Users\Domain\UserRepository;
use Orbel\Application\Caller;
use Orbel\Security\Sessions;

final readonly class SuspendUser
{
    public function __construct(private UserRepository $users, private Sessions $sessions) {}

    public function run(Caller $caller, UserId $userId): void
    {
        $user = $this->users->get($userId);
        $user->suspend();
        $this->users->save($user);
        $this->sessions->endAll($userId->value);
    }
}

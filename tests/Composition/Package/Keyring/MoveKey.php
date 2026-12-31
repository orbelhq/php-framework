<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Application\Caller;
use Orbel\Security\CallerCheck;
use Orbel\Security\UserProvider;
use Orbel\Security\WrongCredentials;

final readonly class MoveKey
{
    public function __construct(private ?UserProvider $users, private CallerCheck $callers) {}

    public function run(Caller $caller, MoveKeyInput $input): MovedKey
    {
        $userId = $this->users?->findByEmail($input->email) ?? '';

        if ($this->users?->hasPassword($userId) !== true) {
            throw new WrongCredentials();
        }

        $left = (string) $this->users->getEmail($userId);
        $this->users->changeEmail($userId, $input->newEmail);

        $known = $this->callers->authenticate($input->authorization, $caller->address);

        return new MovedKey($left, $known->isByPassword());
    }
}

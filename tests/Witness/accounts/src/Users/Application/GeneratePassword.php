<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Orbel\Application\Caller;
use Orbel\Security\Password;

final readonly class GeneratePassword
{
    public function run(Caller $caller): GeneratedPasswordView
    {
        return new GeneratedPasswordView(Password::generate());
    }
}

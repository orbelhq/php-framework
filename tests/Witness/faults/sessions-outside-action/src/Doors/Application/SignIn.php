<?php

declare(strict_types=1);

namespace SessionsOutsideAction\Doors\Application;

use Orbel\Application\Caller;
use Orbel\Security\NewSession;

final readonly class SignIn
{
    public function __construct(private SessionOpener $opener) {}

    public function run(Caller $caller, SignInInput $input): NewSession
    {
        return $this->opener->open($caller, $input->email);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;
use Orbel\Security\NewSession;
use Orbel\Security\WrongCredentials;

final readonly class SignInWithCard
{
    public function run(Caller $caller, SignInWithCardInput $input): NewSession
    {
        if ($input->code !== 'right') {
            throw new WrongCredentials();
        }

        return new NewSession("the token of {$input->card}", $caller->now);
    }
}

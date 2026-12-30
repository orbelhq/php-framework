<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\EmailAddress;
use Orbel\Validation\Length;

final class SignInInput
{
    public EmailAddress $email;

    public string $password;

    #[Length(0, 100)]
    public string $deviceName = '';
}

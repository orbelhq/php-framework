<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\EmailAddress;

interface PasswordHolders
{
    public function find(EmailAddress $email): ?PasswordHolder;
}

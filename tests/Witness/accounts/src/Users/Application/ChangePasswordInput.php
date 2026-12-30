<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

final class ChangePasswordInput
{
    public string $currentPassword;

    public string $newPassword;
}

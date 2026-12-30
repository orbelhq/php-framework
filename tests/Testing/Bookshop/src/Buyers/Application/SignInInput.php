<?php

declare(strict_types=1);

namespace Bookshop\Buyers\Application;

use Orbel\Validation\Length;

final class SignInInput
{
    #[Length(1, 40)]
    public string $name;

    #[Length(1, 40)]
    public ?string $newPassword = null;
}

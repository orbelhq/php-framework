<?php

declare(strict_types=1);

namespace Newsroom\Readers\Application;

use Orbel\Validation\Length;

final class SignInInput
{
    #[Length(1, 40)]
    public string $name;
}

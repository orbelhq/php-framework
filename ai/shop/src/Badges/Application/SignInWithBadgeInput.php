<?php

declare(strict_types=1);

namespace App\Badges\Application;

use Orbel\Validation\Length;

final class SignInWithBadgeInput
{
    #[Length(1, 100)]
    public string $badge;

    #[Length(0, 100)]
    public string $deviceName = '';
}

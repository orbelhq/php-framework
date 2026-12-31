<?php

declare(strict_types=1);

namespace App\Badges\Application;

use App\Badges\Domain\UserId;

final class GiveBadgeInput
{
    public UserId $userId;
}

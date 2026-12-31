<?php

declare(strict_types=1);

namespace App\Badges\Application;

use Orbel\Application\View;

final readonly class BadgeOwner extends View
{
    public function __construct(public string $userId) {}
}

<?php

declare(strict_types=1);

namespace Accounts\Reminders\Application;

use Orbel\Application\View;

final readonly class Reader extends View
{
    public function __construct(public string $userId) {}
}

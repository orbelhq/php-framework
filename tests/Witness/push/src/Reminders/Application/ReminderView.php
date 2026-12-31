<?php

declare(strict_types=1);

namespace Accounts\Reminders\Application;

use Accounts\Reminders\Domain\ReminderId;
use Orbel\Application\View;

final readonly class ReminderView extends View
{
    public function __construct(public ReminderId $id) {}
}

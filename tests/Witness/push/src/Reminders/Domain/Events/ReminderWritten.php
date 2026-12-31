<?php

declare(strict_types=1);

namespace Accounts\Reminders\Domain\Events;

use Accounts\Reminders\Domain\ReminderId;

final readonly class ReminderWritten
{
    public function __construct(public ReminderId $reminderId) {}
}

<?php

declare(strict_types=1);

namespace Accounts\Reminders\Domain;

interface ReminderRepository
{
    public function save(Reminder $reminder): void;
}

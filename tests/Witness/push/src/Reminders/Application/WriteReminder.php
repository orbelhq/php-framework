<?php

declare(strict_types=1);

namespace Accounts\Reminders\Application;

use Accounts\Reminders\Domain\Reminder;
use Accounts\Reminders\Domain\ReminderId;
use Accounts\Reminders\Domain\ReminderRepository;
use Orbel\Application\Caller;

final readonly class WriteReminder
{
    public function __construct(private ReminderRepository $reminders) {}

    public function run(Caller $caller): ReminderView
    {
        $reminder = Reminder::write(ReminderId::new(), $caller->id);
        $this->reminders->save($reminder);

        return ReminderView::of($reminder);
    }
}

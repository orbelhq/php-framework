<?php

declare(strict_types=1);

namespace Accounts\Reminders\Application;

use Accounts\Reminders\Domain\ReminderId;
use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\PushMessage;

final readonly class ReminderNotification extends Notification
{
    public function __construct(private ReminderQueries $reminders) {}

    public function toPush(Caller $caller, ReminderId $reminderId): PushMessage
    {
        $reader = $this->reminders->getReader($caller, $reminderId);

        return new PushMessage($reader->userId, 'Reminder', "Reminder {$reminderId->value} is waiting.");
    }
}

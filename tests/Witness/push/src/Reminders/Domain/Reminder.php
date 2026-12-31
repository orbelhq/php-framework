<?php

declare(strict_types=1);

namespace Accounts\Reminders\Domain;

use Accounts\Reminders\Domain\Events\ReminderWritten;
use Orbel\Domain\AggregateRoot;

final class Reminder extends AggregateRoot
{
    private function __construct(public readonly ReminderId $id, public readonly string $userId) {}

    public static function write(ReminderId $id, string $userId): self
    {
        $reminder = new self($id, $userId);
        $reminder->record(new ReminderWritten($reminder->id));

        return $reminder;
    }
}

<?php

declare(strict_types=1);

namespace Accounts\Reminders\Infrastructure;

use Accounts\Reminders\Domain\Reminder;
use Accounts\Reminders\Domain\ReminderRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlReminderRepository implements ReminderRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Reminder $reminder): void
    {
        $this->database->save('reminders', $reminder);
    }
}

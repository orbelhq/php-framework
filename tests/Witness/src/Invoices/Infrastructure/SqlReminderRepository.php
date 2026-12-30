<?php

declare(strict_types=1);

namespace Witness\Invoices\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Witness\Invoices\Domain\Reminder;
use Witness\Invoices\Domain\ReminderRepository;

final readonly class SqlReminderRepository implements ReminderRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Reminder $reminder): void
    {
        $this->database->save('installment_reminders', $reminder);
    }
}

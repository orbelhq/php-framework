<?php

declare(strict_types=1);

namespace Accounts\Reminders\Infrastructure;

use Accounts\Reminders\Application\Reader;
use Accounts\Reminders\Application\ReminderQueries;
use Accounts\Reminders\Domain\ReminderId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlReminderQueries implements ReminderQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getReader(Caller $caller, ReminderId $reminderId): Reader
    {
        return $this->reads->get(Reader::class, 'FROM reminders WHERE id = ?', $reminderId);
    }
}

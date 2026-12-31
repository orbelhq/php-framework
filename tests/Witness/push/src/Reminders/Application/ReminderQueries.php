<?php

declare(strict_types=1);

namespace Accounts\Reminders\Application;

use Accounts\Reminders\Domain\ReminderId;
use Orbel\Application\Caller;

interface ReminderQueries
{
    public function getReader(Caller $caller, ReminderId $reminderId): Reader;
}

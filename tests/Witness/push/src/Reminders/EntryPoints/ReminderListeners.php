<?php

declare(strict_types=1);

use Accounts\Reminders\Application\ReminderNotification;
use Orbel\Jobs\Listen;

Listen::to('ReminderWritten', ReminderNotification::class);

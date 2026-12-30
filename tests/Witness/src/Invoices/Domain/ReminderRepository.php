<?php

declare(strict_types=1);

namespace Witness\Invoices\Domain;

interface ReminderRepository
{
    public function save(Reminder $reminder): void;
}

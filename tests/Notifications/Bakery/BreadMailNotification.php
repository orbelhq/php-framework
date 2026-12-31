<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Application\Caller;
use Orbel\Notifications\EmailMessage;
use Orbel\Notifications\Notification;

final readonly class BreadMailNotification extends Notification
{
    public function toEmail(Caller $caller): EmailMessage
    {
        return new EmailMessage('ada@example.com', 'Bread', 'Good bread!');
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\SmsMessage;

/** The name of its method does not begin as a channel. */
final readonly class ShortNotification extends Notification
{
    public function sms(Caller $caller): SmsMessage
    {
        return new SmsMessage(null, 'Good bread!');
    }
}

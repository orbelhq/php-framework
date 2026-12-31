<?php

declare(strict_types=1);

namespace NoSmsCompany\Flowers\Application;

use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\SmsMessage;

final readonly class FlowerGrownNotification extends Notification
{
    public function toSms(Caller $caller, string $phone): SmsMessage
    {
        return new SmsMessage($phone, 'Your flower is here.');
    }
}

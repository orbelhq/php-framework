<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\SmsMessage;
use Orbel\Tests\Jobs\Bakery\BreadId;

final readonly class BreadSoldNotification extends Notification
{
    public function toSms(Caller $caller, BreadId $breadId): SmsMessage
    {
        return new SmsMessage('+22801', "Your bread {$breadId->value} is sold.");
    }

    public function toLetter(Caller $caller): Letter
    {
        return new Letter('Bakery street');
    }
}

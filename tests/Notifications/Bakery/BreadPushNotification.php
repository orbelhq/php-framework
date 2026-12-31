<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\PushMessage;

final readonly class BreadPushNotification extends Notification
{
    public function toPush(Caller $caller): PushMessage
    {
        return new PushMessage('ada', 'Bread', 'It is warm.');
    }
}

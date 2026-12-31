<?php

declare(strict_types=1);

namespace Newsroom\News\Application;

use Orbel\Application\Caller;
use Orbel\Notifications\Notification;
use Orbel\Notifications\PushMessage;

final readonly class NewsNotification extends Notification
{
    public function toPush(Caller $caller, string $readerId): PushMessage
    {
        return new PushMessage($readerId, 'News', 'Something happened.');
    }
}

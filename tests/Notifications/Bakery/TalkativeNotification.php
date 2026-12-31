<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Application\Caller;
use Orbel\Notifications\Notification;

/** Its only public method is not a channel. */
final readonly class TalkativeNotification extends Notification
{
    public function sentence(Caller $caller): string
    {
        return 'Good bread!';
    }
}

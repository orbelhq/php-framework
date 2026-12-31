<?php

declare(strict_types=1);

namespace Orbel\Notifications;

/**
 * A company that sends SMS. Its class calls it with `Http`, and lets the errors through. The last call is the one that
 * sends: when the company refuses it, another one takes the message.
 */
interface SmsProvider
{
    public function send(SmsMessage $sms): void;
}

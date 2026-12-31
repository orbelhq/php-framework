<?php

declare(strict_types=1);

namespace Orbel\Notifications;

/** @internal */
interface Sender
{
    public function send(Message $message, string $to): void;
}

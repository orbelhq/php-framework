<?php

declare(strict_types=1);

namespace Orbel\Notifications;

/** What a channel sends. Nothing leaves when `to` is null: no address, or a person who does not want it. */
interface Message
{
    public ?string $to { get; }
}

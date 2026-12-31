<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use Override;

final readonly class SmsMessage implements Message
{
    /** @param ?string $to the phone number, or `null` to send nothing */
    public function __construct(#[Override] public ?string $to, public string $text) {}
}

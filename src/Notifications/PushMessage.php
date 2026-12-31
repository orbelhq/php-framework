<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use Override;

final readonly class PushMessage implements Message
{
    /** @param ?string $to the `id` of the person in a notification, and one of their devices in a `PushProvider` */
    public function __construct(
        #[Override]
        public ?string $to,
        public string $title,
        public string $text,
    ) {}
}

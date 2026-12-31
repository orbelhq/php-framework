<?php

declare(strict_types=1);

namespace Florist\Notifications\Application;

use Orbel\Notifications\Message;
use Override;

final readonly class WhatsappMessage implements Message
{
    public function __construct(#[Override] public ?string $to, public string $text) {}
}

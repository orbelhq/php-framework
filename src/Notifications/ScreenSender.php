<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use Orbel\Application\Json;
use Override;

/**
 * Shows the message to a developer, whose project has no company for it yet (B35).
 *
 * @internal
 */
final readonly class ScreenSender implements Sender
{
    #[Override]
    public function send(Message $message, string $to): void
    {
        foreach (get_object_vars($message) as $field => $value) {
            file_put_contents('php://output', "{$field}: " . Json::text($value) . "\n");
        }
    }
}

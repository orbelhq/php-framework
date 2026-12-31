<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use Orbel\Validation\Length;

/** @internal */
final class SendWebhookInput
{
    /** The same at each try, so that the target does it once. */
    public string $webhookId;

    public string $targetId;

    public string $url;

    public int $secretNumber;

    #[Length(1, Webhooks::MAX_BYTES)]
    public string $body;
}

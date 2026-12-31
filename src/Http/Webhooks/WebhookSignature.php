<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use SensitiveParameter;

/** How a service signs, when it does not follow Standard Webhooks. */
interface WebhookSignature
{
    /**
     * Compare the signature before you read the message.
     *
     * @return ?ReceivedWebhook null when the signature is wrong or too old
     */
    public function verify(WebhookRequest $request, #[SensitiveParameter] string $secret): ?ReceivedWebhook;
}

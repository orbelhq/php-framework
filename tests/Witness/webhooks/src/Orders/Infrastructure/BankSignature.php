<?php

declare(strict_types=1);

namespace Market\Orders\Infrastructure;

use Orbel\Http\Webhooks\ReceivedWebhook;
use Orbel\Http\Webhooks\WebhookRequest;
use Orbel\Http\Webhooks\WebhookSignature;
use Override;
use SensitiveParameter;

final readonly class BankSignature implements WebhookSignature
{
    #[Override]
    public function verify(WebhookRequest $request, #[SensitiveParameter] string $secret): ?ReceivedWebhook
    {
        $time = $request->header('Bank-Timestamp');
        $expected = hash_hmac('sha256', "{$time}.{$request->body}", $secret);

        if (!$request->isRecent($time) || !hash_equals($expected, $request->header('Bank-Signature'))) {
            return null;
        }

        $message = $request->json();

        return new ReceivedWebhook($message['id'] ?? null, $message['type'] ?? null, $message['data'] ?? null);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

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
        $isSigned = hash_equals(hash_hmac('sha256', $request->body, $secret), $request->header('bank-signature'));

        return $isSigned ? new ReceivedWebhook('transfer_1', 'crate.sent', $request->json()) : null;
    }
}

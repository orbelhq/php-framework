<?php

declare(strict_types=1);

namespace Orbel\Tests\Webhooks;

use Orbel\Webhooks\ReceivedWebhook;
use Orbel\Webhooks\WebhookRequest;
use Orbel\Webhooks\WebhookSignature;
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

<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use Orbel\Application\Caller;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Persistence\Transaction\Transaction;

/** @internal */
final readonly class SendWebhook
{
    private const int GONE = 410;

    public function __construct(
        private SendingKeys $keys,
        private Transaction $transaction,
        private Outbox $outbox,
    ) {}

    public function run(Caller $caller, SendWebhookInput $input): void
    {
        try {
            Http::withHeaders($this->headers($input, $caller->now->getTimestamp()))
                ->withBody($input->body, 'application/json')
                ->withTimeout('15 seconds')
                ->toSubscriber()
                ->post($input->url);
        } catch (ServiceFailed $failure) {
            if ($failure->response?->status !== self::GONE) {
                throw $failure;
            }

            $gone = new WebhookGone($input->targetId);
            $this->transaction->run(fn() => $this->outbox->add("webhook_targets {$gone->targetId}", [$gone]));
        }
    }

    /** @return array<string, string> */
    private function headers(SendWebhookInput $input, int $time): array
    {
        $signed = "{$input->webhookId}.{$time}.{$input->body}";
        $signatures = array_map(
            static fn(string $secret): string => StandardSignature::of($secret, $signed),
            $this->keys->secretsOf($input->targetId, $input->secretNumber),
        );

        return [
            'webhook-id' => $input->webhookId,
            'webhook-timestamp' => (string) $time,
            'webhook-signature' => implode(' ', $signatures),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Webhooks\Webhook;
use Orbel\Tests\Http\Webhooks\BankSignature;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Depot\AddCrate;
use Orbel\Tests\Routing\Depot\RemoveCrate;

/** A site where a supplier says what it sends. */
final readonly class WebhookSite
{
    public Site $site;

    public function __construct(public TestDatabase $base, int $requestsPerMinute = 1_000_000)
    {
        $this->site = new Site(
            static fn(): array => [
                Webhook::receive('/v1/webhooks/crates', 'CRATE_WEBHOOK_SECRET')
                    ->on('crate.sent', AddCrate::class)
                    ->on('crate.lost', RemoveCrate::class)
                    ->on('crate.moved', FillEachPlace::class),
                Webhook::receive('/v1/webhooks/bank', 'BANK_WEBHOOK_SECRET')
                    ->signedBy(BankSignature::class)
                    ->on('crate.sent', AddCrate::class),
            ],
            database: $base,
            requestsPerMinute: $requestsPerMinute,
            settings: [
                'CRATE_WEBHOOK_SECRET' => 'whsec_' . base64_encode('key'),
                'BANK_WEBHOOK_SECRET' => 'secret',
            ],
            users: new UnreadableSessions(),
        );
    }

    public static function inMemory(): self
    {
        return new self(TestDatabase::withCrates('sqlite:'));
    }

    /** @param array<string, string> $headers others that the service sends */
    public function send(string $body, string $id = 'msg_1', array $headers = []): OutgoingResponse
    {
        $time = (string) $this->site->clock->now()->getTimestamp();
        $signature = base64_encode(hash_hmac('sha256', "{$id}.{$time}.{$body}", 'key', binary: true));

        return $this->site->call('POST /v1/webhooks/crates', $body, [
            'webhook-id' => $id,
            'webhook-timestamp' => $time,
            'webhook-signature' => "v1,{$signature}",
            ...$headers,
        ]);
    }

    public static function crate(string $label, string $others = ''): string
    {
        return "{\"type\":\"crate.sent\",\"data\":{\"label\":\"{$label}\"{$others}}}";
    }

    /** @return list<string> */
    public function crates(): array
    {
        return CrateSite::labels($this->base);
    }
}

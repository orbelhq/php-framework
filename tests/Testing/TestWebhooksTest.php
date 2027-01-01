<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use LogicException;
use Orbel\Http\Message\Body;
use Orbel\Http\Message\Request;
use Orbel\Http\Webhooks\ReceivedWebhook;
use Orbel\Http\Webhooks\StandardSignature;
use Orbel\Http\Webhooks\WebhookRequest;
use Orbel\Testing\TestComposition;
use PHPUnit\Framework\TestCase;

final class TestWebhooksTest extends TestCase
{
    private const string MARKET = __DIR__ . '/../Witness/webhooks';

    private const string NEW_SECRET = 'whsec_bmV3';

    private const string OLD_SECRET = 'whsec_b2xk';

    private const int MAX_BYTES = 1_000;

    public function testSignsWithTheNewSecretWhileItChanges(): void
    {
        $request = self::requestTo('/v1/webhooks/cards');
        $now = self::market()->now();
        $body = Body::text($request, self::MAX_BYTES);
        $received = new WebhookRequest($body, $now, $request->header(...), self::MAX_BYTES);

        $webhook = new StandardSignature()->verify($received, self::NEW_SECRET);

        self::assertSame(['msg_1', 'payment.succeeded'], [$webhook?->id, $webhook?->type]);
        self::assertNull(new StandardSignature()->verify($received, self::OLD_SECRET));
    }

    public function testRefusesAnAddressThatReceivesNoWebhook(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Write Webhook::receive('/v1/orders', …) in the routes (B14).");

        self::requestTo('/v1/orders');
    }

    public function testRefusesToSignAsAServiceThatHasItsOwnSignature(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Test the action with ->run(…) (B14).');

        self::requestTo('/v1/webhooks/bank');
    }

    public function testRefusesATypeThatTheProjectIgnores(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Write ->on('payment.suceeded', …) in the routes (B16).");

        self::requestTo('/v1/webhooks/cards', 'payment.suceeded');
    }

    private static function requestTo(string $address, string $type = 'payment.succeeded'): Request
    {
        $market = self::market();
        $webhook = new ReceivedWebhook('msg_1', $type, ['amount' => 5]);

        return $market->webhooks()->request($address, $webhook, $market->now());
    }

    private static function market(): TestComposition
    {
        return new TestComposition(self::MARKET, [
            'CARD_WEBHOOK_SECRET' => self::NEW_SECRET . ', ' . self::OLD_SECRET,
            'WALLET_WEBHOOK_SECRET' => self::OLD_SECRET,
            'BANK_WEBHOOK_SECRET' => 'bank',
        ]);
    }
}

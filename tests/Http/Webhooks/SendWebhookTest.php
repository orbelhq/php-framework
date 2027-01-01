<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Webhooks\SendingKeys;
use Orbel\Http\Webhooks\SendWebhook;
use Orbel\Http\Webhooks\SendWebhookInput;
use Orbel\Http\Webhooks\StandardSignature;
use Orbel\Http\Webhooks\WebhookGone;
use Orbel\Http\Webhooks\WebhookRequest;
use Orbel\Http\Webhooks\WebhookTarget;
use Orbel\Tests\Http\Client\Answers;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SendWebhookTest extends TestCase
{
    private const string KEY = 'the-key-of-the-webhooks-of-a-shop';

    private const string TIME = '2026-12-30T03:00:00Z';

    private const string BODY = '{"type":"order.shipped","data":{"orderId":"o1"}}';

    #[Override]
    protected function tearDown(): void
    {
        Http::stopFaking();
    }

    public function testSendsTheBodyAsItWasKept(): void
    {
        $request = self::sent();

        self::assertSame(['POST', 'https://shop.example.com/hooks'], [$request->method, $request->url]);
        self::assertSame(self::BODY, $request->body);
        self::assertSame('application/json', $request->header('content-type'));
    }

    public function testCallsASubscriberFor15Seconds(): void
    {
        $options = self::sent()->options;

        self::assertSame(15, $options->seconds);
        self::assertTrue($options->isToSubscriber);
    }

    #[TestWith([3], 'the new one')]
    #[TestWith([2], 'the one before')]
    public function testSignsForTheSecretsThatTheTargetCanHave(int $secretNumber): void
    {
        $request = self::sent();
        $target = new WebhookTarget('t1', $request->url, $secretNumber);

        $webhook = new StandardSignature()->verify(
            new WebhookRequest($request->body, new DateTimeImmutable(self::TIME), $request->header(...), 1_048_576),
            SendingKeys::of(self::KEY)->secretFor($target),
        );

        self::assertSame('w1', $webhook?->id);
        self::assertSame('order.shipped', $webhook->type);
    }

    public function testTellsTheProjectThatATargetIsGone(): void
    {
        Http::fake(410);
        $base = TestDatabase::withCrates('sqlite:');

        self::send($base);

        self::assertEquals([['webhook_targets t1', [new WebhookGone('t1')]]], $base->sent->all);
    }

    public function testLeavesAnotherFailureToTheQueue(): void
    {
        Http::fake(404);
        $base = TestDatabase::withCrates('sqlite:');

        $failure = Answers::failureOf(static fn(): null => self::send($base));

        self::assertInstanceOf(ServiceFailed::class, $failure);
        self::assertSame([], $base->sent->all);
    }

    private static function sent(): HttpRequest
    {
        Http::fake(204);
        self::send(TestDatabase::withCrates('sqlite:'));

        return Http::sent()[0] ?? self::fail('Nothing was sent.');
    }

    private static function send(TestDatabase $base): null
    {
        $input = new SendWebhookInput();
        $input->webhookId = 'w1';
        $input->targetId = 't1';
        $input->url = 'https://shop.example.com/hooks';
        $input->secretNumber = 3;
        $input->body = self::BODY;

        $caller = Caller::system(new DateTimeImmutable(self::TIME));
        new SendWebhook(SendingKeys::of(self::KEY), $base->transaction, $base->sent)->run($caller, $input);

        return null;
    }
}

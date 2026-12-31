<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Endpoint;

use Orbel\Tests\Http\Server\WebhookSite;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WebhookEndpointTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesOnceAWebhookThatComesTwice(string $server): void
    {
        $webhooks = new WebhookSite(TestDatabase::withCrates($server));

        $first = $webhooks->send(WebhookSite::crate('Books'));
        $second = $webhooks->send(WebhookSite::crate('Books'));

        self::assertSame([204, 204], [$first->status, $second->status]);
        self::assertSame(['Books'], $webhooks->crates());
    }

    public function testDoesAWebhookThatComesAgainAfterItsActionFailed(): void
    {
        $webhooks = WebhookSite::inMemory();

        self::assertSame(500, $webhooks->send(WebhookSite::crate('Books', ',"fails":true'))->status);
        self::assertSame(204, $webhooks->send(WebhookSite::crate('Books'))->status);
        self::assertSame(['Books'], $webhooks->crates());
    }

    public function testRefusesANumberForAText(): void
    {
        $webhooks = WebhookSite::inMemory();

        self::assertSame(422, $webhooks->send('{"type":"crate.sent","data":{"label":7.5}}')->status);
        self::assertSame([], $webhooks->crates());
    }

    public function testRefusesAWrongSignature(): void
    {
        $webhooks = WebhookSite::inMemory();

        $refusal = $webhooks->send(WebhookSite::crate('Books'), headers: ['webhook-signature' => 'v1,AAAA']);

        self::assertSame([401, 'unauthenticated'], [$refusal->status, $refusal->errorCode]);
        self::assertSame('Bearer', $refusal->headers['WWW-Authenticate'] ?? '');
        self::assertSame([], $webhooks->crates());
    }

    #[TestWith(['{"type":"crate.painted","data":{"label":"Books"}}'], 'another type')]
    #[TestWith(['{"note":"Books"}'], 'no type')]
    #[TestWith(['[5]'], 'a list')]
    #[TestWith(['{"type":"crate.painted","data":"Books"}'], 'another type with other data')]
    public function testIgnoresATypeThatTheProjectDoesNotDeclare(string $body): void
    {
        $webhooks = WebhookSite::inMemory();

        self::assertSame(204, $webhooks->send($body)->status);
        self::assertSame([], $webhooks->crates());
    }

    public function testDoesWhatASignatureOfTheProjectAccepts(): void
    {
        $webhooks = WebhookSite::inMemory();
        $body = '{"label":"Books"}';
        $signed = ['bank-signature' => hash_hmac('sha256', $body, 'secret')];

        self::assertSame(204, $webhooks->site->call('POST /v1/webhooks/bank', $body, $signed)->status);
        self::assertSame(['Books'], $webhooks->crates());
    }

    /** What a service sends beside its message is not for the API. */
    #[TestWith(['accept', 'text/html'])]
    #[TestWith(['content-type', 'text/plain'])]
    #[TestWith(['idempotency-key', 'short'])]
    public function testDoesNotReadTheOtherHeaders(string $name, string $value): void
    {
        $webhooks = WebhookSite::inMemory();

        self::assertSame(204, $webhooks->send(WebhookSite::crate('Books'), headers: [$name => $value])->status);
    }

    public function testStopsAnUnsignedMessageBeforeTheMiddlewares(): void
    {
        $steps = WebhookSite::inMemory()->site->steps('POST /v1/webhooks/crates', '{}');

        self::assertSame(['step.route_ms', 'step.caller_ms', 'step.default_limit_ms'], array_keys($steps));
    }

    public function testNeverLooksForASession(): void
    {
        $webhooks = WebhookSite::inMemory();
        $session = ['authorization' => 'Bearer ' . str_repeat('a', 43)];

        self::assertSame(204, $webhooks->send(WebhookSite::crate('Books'), headers: $session)->status);
    }

    #[TestWith(['{"type":"crate.lost"}', 422, 'data'], 'no data')]
    #[TestWith(['{"type":"crate.lost","data":["Books"]}', 422, 'data'], 'data without names')]
    #[TestWith(['nope', 400, ''], 'not in JSON')]
    public function testSaysInTheLogsWhatIsWrongInASignedMessage(string $body, int $status, string $field): void
    {
        $webhooks = WebhookSite::inMemory();
        $logs = Reader::ofTheLogs();

        self::assertSame($status, $webhooks->send($body)->status);
        $lines = $logs->lines();
        self::assertSame(
            ['input_validation_fail', '203.0.113.7', $field],
            [$lines[0]['event.name'] ?? '', $lines[0]['client.address'] ?? '', $lines[0]['fields'] ?? ''],
        );
    }

    public function testCountsTheRequestsOfAnAddressThatSignsNothing(): void
    {
        $webhooks = new WebhookSite(TestDatabase::withCrates('sqlite:'), requestsPerMinute: 1);
        $webhooks->send('{}', headers: ['webhook-signature' => '']);

        self::assertSame(429, $webhooks->send('{}', headers: ['webhook-signature' => ''])->status);
    }

    public function testRefusesABodyThatIsTooLarge(): void
    {
        $webhooks = WebhookSite::inMemory();

        self::assertSame(413, $webhooks->send(str_repeat('a', (1 << 20) + 1))->status);
    }

    public function testNamesAFieldThatIsWrongAndForgetsTheMessage(): void
    {
        $webhooks = WebhookSite::inMemory();

        $refusal = $webhooks->send('{"type":"crate.sent","data":{}}');

        self::assertSame([422, 'invalid_input'], [$refusal->status, $refusal->errorCode]);
        self::assertStringContainsString('"field":"label"', $refusal->content);
        self::assertSame(204, $webhooks->send(WebhookSite::crate('Books'))->status);
        self::assertSame(['Books'], $webhooks->crates());
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use App\Invoices\Infrastructure\BankSignature;
use DateTimeImmutable;
use Orbel\Http\Webhooks\WebhookRequest;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ShopSignatureTest extends TestCase
{
    private const string BODY = '{"id":"transfer-1","type":"transfer.received","data":{"invoiceId":"1"}}';

    private const int NOW = 1_800_000_000;

    public function testKnowsWhatTheBankSigned(): void
    {
        self::assertSame('transfer-1', new BankSignature()->verify(self::request('secret'), 'secret')?->id);
    }

    public function testRefusesAnotherSecret(): void
    {
        self::assertNull(new BankSignature()->verify(self::request('other'), 'secret'));
    }

    #[TestWith([300, true], 'five minutes later')]
    #[TestWith([301, false], 'more than five minutes later')]
    public function testRefusesAnOldMessageThatIsWellSigned(int $seconds, bool $isAccepted): void
    {
        $webhook = new BankSignature()->verify(self::request('secret', self::NOW - $seconds), 'secret');

        self::assertSame($isAccepted, $webhook !== null);
    }

    private static function request(string $secret, int $time = self::NOW): WebhookRequest
    {
        $headers = [
            'Bank-Timestamp' => (string) $time,
            'Bank-Signature' => hash_hmac('sha256', "{$time}." . self::BODY, $secret),
        ];

        return new WebhookRequest(
            self::BODY,
            new DateTimeImmutable('@' . self::NOW),
            static fn(string $name): string => $headers[$name] ?? '',
            1_048_576,
        );
    }
}

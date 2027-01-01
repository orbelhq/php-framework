<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Orbel\Config\Settings;
use Orbel\Http\Webhooks\WebhookRequest;
use Orbel\Http\Webhooks\WebhookVerifier;
use Orbel\Routing\WebhookService;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class WebhookVerifierTest extends TestCase
{
    #[TestWith(['new', true])]
    #[TestWith(['old', true])]
    #[TestWith(['another', false])]
    public function testAcceptsTheNewSecretAndTheOldOne(string $secret, bool $isAccepted): void
    {
        $webhook = self::verifier('new, old', BankSignature::class)->verify(self::signedWith($secret));

        self::assertSame($isAccepted, $webhook !== null);
    }

    #[TestWith([''], 'missing')]
    #[TestWith(['new,'], 'nothing after the comma')]
    #[TestWith(['new,old,older'], 'three secrets')]
    public function testRefusesAWrongSettingAndNamesIt(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('BANK_WEBHOOK_SECRET');

        self::verifier($value, BankSignature::class);
    }

    public function testRefusesAKeyThatTheStandardCannotRead(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('BANK_WEBHOOK_SECRET is wrong. Write whsec_');

        self::verifier('whsec_' . base64_encode('new') . ',whsec_***', null);
    }

    public function testNeverRepeatsASecretThatItRefuses(): void
    {
        try {
            self::verifier('whsec_se*cret', null);
            self::fail('It is accepted.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringNotContainsString('se*cret', $refusal->getMessage());
        }
    }

    public function testRefusesAClassThatChecksNothing(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('implements WebhookSignature');

        self::verifier('new', stdClass::class);
    }

    /** @param ?class-string $signature */
    private static function verifier(string $value, ?string $signature): WebhookVerifier
    {
        $service = new WebhookService('BANK_WEBHOOK_SECRET');
        $service->signature = $signature;

        return WebhookVerifier::of(
            $service,
            new Settings(['BANK_WEBHOOK_SECRET' => $value]),
            static fn(string $class): object => new $class(),
        );
    }

    private static function signedWith(string $secret): WebhookRequest
    {
        $signature = hash_hmac('sha256', '{}', $secret);

        return new WebhookRequest('{}', new DateTimeImmutable(), static fn(): string => $signature, 1_048_576);
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use DateTimeImmutable;
use InvalidArgumentException;
use Orbel\Http\Webhooks\StandardSignature;
use Orbel\Http\Webhooks\WebhookRequest;
use Orbel\Validation\JsonNumber;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** The values are the ones of the tests of https://github.com/standard-webhooks/standard-webhooks. */
final class StandardSignatureTest extends TestCase
{
    private const string SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    private const string BODY = '{"test": 2432232314}';

    private const array HEADERS = [
        'webhook-id' => 'msg_p5jXN8AQM9LWM0D4loKWxJek',
        'webhook-timestamp' => '1614265330',
        'webhook-signature' => 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=',
    ];

    public function testKnowsTheSignatureOfTheOfficialLibraries(): void
    {
        $webhook = new StandardSignature()->verify(self::request(), self::SECRET);

        self::assertSame('msg_p5jXN8AQM9LWM0D4loKWxJek', $webhook?->id);
    }

    public function testFindsTheRightSignatureAmongSeveral(): void
    {
        $signatures = 'v1,AAAA v2,BBBB ' . self::HEADERS['webhook-signature'];
        $request = self::request(['webhook-signature' => $signatures]);

        self::assertNotNull(new StandardSignature()->verify($request, self::SECRET));
    }

    /** @param array<string, string> $wrong */
    #[TestWith([['webhook-id' => 'msg_other']], 'another number')]
    #[TestWith([['webhook-id' => '']], 'no number')]
    #[TestWith([['webhook-timestamp' => '1614265331']], 'another time')]
    #[TestWith([['webhook-timestamp' => '']], 'no time')]
    #[TestWith([['webhook-signature' => '']], 'no signature')]
    #[TestWith([['webhook-signature' => 'v2,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=']], 'another version')]
    public function testRefusesWhatTheServiceDidNotSign(array $wrong): void
    {
        self::assertNull(new StandardSignature()->verify(self::request($wrong), self::SECRET));
    }

    public function testRefusesAnotherSecret(): void
    {
        self::assertNull(new StandardSignature()->verify(self::request(), 'whsec_' . base64_encode('another key')));
    }

    #[TestWith(['2021-02-25T15:07:10Z', true], 'five minutes later')]
    #[TestWith(['2021-02-25T15:07:11Z', false], 'more than five minutes later')]
    public function testRefusesAnOldMessageThatIsWellSigned(string $now, bool $isAccepted): void
    {
        $webhook = new StandardSignature()->verify(self::request(now: $now), self::SECRET);

        self::assertSame($isAccepted, $webhook !== null);
    }

    public function testRefusesANumberThatIsMissingEvenWhenItIsSigned(): void
    {
        $signature = base64_encode(hash_hmac('sha256', '.1614265330.' . self::BODY, 'key', binary: true));
        $request = self::request(['webhook-id' => '', 'webhook-signature' => "v1,{$signature}"]);

        self::assertNull(new StandardSignature()->verify($request, 'whsec_' . base64_encode('key')));
    }

    #[TestWith(['{"type":"order.paid","data":{"amount":12.50}}', new JsonNumber('12.50')], 'a number')]
    #[TestWith(['{"type":"order.paid","data":{"amount":"12.50"}}', '12.50'], 'a text')]
    public function testNeverTakesANumberForAText(string $body, mixed $amount): void
    {
        $webhook = new StandardSignature()->verify(self::signed($body), 'whsec_' . base64_encode('key'));

        self::assertEquals((object) ['amount' => $amount], $webhook?->data);
    }

    #[TestWith(['{"type":"order.paid","data":[1]}', 'order.paid', [1]], 'a list')]
    #[TestWith(['{"type":"order.paid"}', 'order.paid', null], 'no data')]
    public function testReadsTheTypeAndTheData(string $body, string $type, mixed $data): void
    {
        $webhook = new StandardSignature()->verify(self::signed($body), 'whsec_' . base64_encode('key'));

        self::assertSame([$type, $data], [$webhook?->type, $webhook?->data]);
    }

    #[TestWith(['whsec_'], 'no key')]
    #[TestWith(['whsec_***'], 'not in base64')]
    #[TestWith(['MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw'], 'without its beginning')]
    public function testRefusesASecretThatIsNotWrittenAsTheStandardSays(string $secret): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('whsec_');

        StandardSignature::key($secret);
    }

    /** @param string $body signed with `key` */
    private static function signed(string $body): WebhookRequest
    {
        $signed = 'msg_p5jXN8AQM9LWM0D4loKWxJek.1614265330.' . $body;
        $signature = base64_encode(hash_hmac('sha256', $signed, 'key', binary: true));

        return self::request(['webhook-signature' => "v1,{$signature}"], body: $body);
    }

    /** @param array<string, string> $changed */
    private static function request(
        array $changed = [],
        string $now = '2021-02-25T15:02:10Z',
        string $body = self::BODY,
    ): WebhookRequest {
        $headers = [...self::HEADERS, ...$changed];

        return new WebhookRequest(
            $body,
            new DateTimeImmutable($now),
            static fn(string $name): string => $headers[$name] ?? '',
            1_048_576,
        );
    }
}

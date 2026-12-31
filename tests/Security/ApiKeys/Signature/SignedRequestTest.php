<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys\Signature;

use DateTimeImmutable;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Security\ApiKeys\Signature\SignatureRefused;
use Orbel\Security\ApiKeys\Signature\SignedRequest;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SignedRequestTest extends TestCase
{
    private const string SECRET = 'acme_secret';

    private const string PARTS = '"@method" "@authority" "@path" "@query"';

    private const string NONCE = '1234567890123456789012';

    private const string END = ';created=1000;keyid="k1";nonce="' . self::NONCE . '"';

    #[DoesNotPerformAssertions]
    public function testAcceptsTheSignatureOfEachPart(): void
    {
        $parameters = '(' . self::PARTS . ' "content-type")' . self::END;
        $base = <<<BASE
            "@method": GET
            "@authority": api.example.com
            "@path": /v1/transfers
            "@query": ?limit=1
            "content-type": application/json
            "@signature-params": {$parameters}
            BASE;

        self::request($parameters, [
            'content-type' => 'application/json',
            'signature' => self::signature($base),
        ])->refuseWrongSignature(self::SECRET);
    }

    #[TestWith(['API.example.com:443', 'api.example.com'], 'the port of https')]
    #[TestWith(['api.example.com:80', 'api.example.com'], 'the port of http')]
    #[TestWith(['api.example.com:8080', 'api.example.com:8080'], 'another port')]
    #[DoesNotPerformAssertions]
    public function testSignsTheAddressWithoutItsUsualPort(string $host, string $authority): void
    {
        $parameters = '("@authority")' . self::END;
        $base = "\"@authority\": {$authority}\n\"@signature-params\": {$parameters}";

        self::request($parameters, ['host' => $host, 'signature' => self::signature($base)])
            ->refuseWrongSignature(self::SECRET);
    }

    #[TestWith(['("@method")', 'acme_other'], 'another secret')]
    #[TestWith(['("@method" "@path")', self::SECRET], 'other parts')]
    #[TestWith(['("@method" "@status")', self::SECRET], 'a part that a request does not have')]
    #[TestWith(['("@method" "x-shop")', self::SECRET], 'a header that was taken away')]
    public function testRefusesAnotherSignature(string $parts, string $secret): void
    {
        $signed = '("@method")' . self::END;
        $signature = self::signature("\"@method\": GET\n\"@signature-params\": {$signed}");

        $this->expectException(SignatureRefused::class);

        self::request($parts . self::END, ['signature' => $signature])->refuseWrongSignature($secret);
    }

    #[TestWith([';keyid="k1";nonce="' . self::NONCE . '"'], 'no time')]
    #[TestWith([';created=1000;nonce="' . self::NONCE . '"'], 'no key')]
    #[TestWith([';created=1000;keyid="k1"'], 'no nonce')]
    #[TestWith([';created=1000;keyid="k1";nonce="123456789012345678901"'], 'a nonce of 21 characters')]
    #[TestWith([self::END . ';alg="ed25519"'], 'another algorithm')]
    public function testRefusesASignatureThatDoesNotSayEverything(string $parameters): void
    {
        $this->expectException(SignatureRefused::class);

        self::request('("@method")' . $parameters);
    }

    #[TestWith([22, true], '22 characters')]
    #[TestWith([64, true], '64 characters')]
    #[TestWith([65, false], '65 characters')]
    public function testAcceptsANonceOf(int $length, bool $isAccepted): void
    {
        $nonce = str_repeat('n', $length);

        if (!$isAccepted) {
            $this->expectException(SignatureRefused::class);
        }

        $request = self::request("(\"@method\");created=1000;keyid=\"k1\";nonce=\"{$nonce}\";alg=\"hmac-sha256\"");
        self::assertSame($nonce, $request->nonce);
    }

    #[TestWith([700, ''], '5 minutes ahead')]
    #[TestWith([1300, ''], '5 minutes old')]
    #[TestWith([1100, ';expires=1100'], 'the last second')]
    #[DoesNotPerformAssertions]
    public function testAcceptsATimeThatIsNear(int $now, string $expires): void
    {
        self::request('("@method")' . self::END . $expires)->refuseWrongTime(new DateTimeImmutable("@{$now}"));
    }

    #[TestWith([699, ''], 'too far ahead')]
    #[TestWith([1301, ''], 'too old')]
    #[TestWith([1101, ';expires=1100'], 'a signature that is over')]
    public function testRefusesAnotherTime(int $now, string $expires): void
    {
        $this->expectException(SignatureRefused::class);

        self::request('("@method")' . self::END . $expires)->refuseWrongTime(new DateTimeImmutable("@{$now}"));
    }

    /** @param array<string, string> $headers */
    #[TestWith(['"@method" "@authority" "@path"', []], 'the query, even when it is empty')]
    #[TestWith([self::PARTS, ['content-type' => 'application/json']], 'the type of the body')]
    #[TestWith([self::PARTS, ['content-digest' => 'sha-256=:YQ==:']], 'the digest of the body')]
    #[TestWith([self::PARTS, ['idempotency-key' => 'one']], 'the key of a request that is sent again')]
    #[TestWith([self::PARTS, ['if-match' => '"1"']], 'the version')]
    #[TestWith([self::PARTS, ['if-none-match' => '"1"']], 'the version that the caller has')]
    #[TestWith([self::PARTS, ['x-shop' => 'north']], 'a header that the action receives')]
    #[TestWith([self::PARTS, ['x-shop' => '']], 'a header that is empty')]
    public function testRefusesAPartThatIsNotSigned(string $parts, array $headers): void
    {
        $this->expectException(SignatureRefused::class);
        $this->expectExceptionMessage('The signature leaves out');

        self::request("({$parts})" . self::END, $headers)->refuseUnsignedParts(['X-Shop']);
    }

    /** @param array<string, string> $headers */
    private static function request(string $parameters, array $headers = []): SignedRequest
    {
        return SignedRequest::of(new Request(
            'GET',
            '/v1/transfers?limit=1',
            ['host' => 'api.example.com', 'signature-input' => "acme={$parameters}", ...$headers],
            IncomingBody::of(''),
        ));
    }

    private static function signature(string $base): string
    {
        return 'acme=:' . base64_encode(hash_hmac('sha256', $base, self::SECRET, binary: true)) . ':';
    }
}

<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use DateTimeImmutable;
use Orbel\Http\Message\Problem;
use Orbel\Http\Webhooks\WebhookRequest;
use Orbel\Validation\JsonNumber;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WebhookRequestTest extends TestCase
{
    private const string NOW = '2026-12-30T10:00:00Z';

    #[TestWith([-301, false], 'too old')]
    #[TestWith([-300, true], 'five minutes ago')]
    #[TestWith([300, true], 'five minutes ahead')]
    #[TestWith([301, false], 'too early')]
    public function testAcceptsFiveMinutesOfDifference(int $seconds, bool $isRecent): void
    {
        $time = (string) (new DateTimeImmutable(self::NOW)->getTimestamp() + $seconds);

        self::assertSame($isRecent, self::request()->isRecent($time));
    }

    #[TestWith([''], 'nothing')]
    #[TestWith(['now'], 'a word')]
    #[TestWith(['-5'], 'before 1970')]
    #[TestWith(['99999999999999999999'], 'too long for an int')]
    public function testRefusesATimeThatIsNotWrittenInSeconds(string $time): void
    {
        self::assertFalse(self::request()->isRecent($time));
    }

    public function testReadsTheBodyInArraysAndKeepsTheDigits(): void
    {
        $request = self::request('{"id":"tr_1","data":{"amount":0.10,"lines":[{"rank":1}],"note":null}}');

        self::assertSame(
            ['id' => 'tr_1', 'data' => ['amount' => '0.10', 'lines' => [['rank' => 1]], 'note' => null]],
            $request->json(),
        );
    }

    public function testReadsTheFieldsAndKeepsANumberApartFromAText(): void
    {
        $fields = self::request('{"amount":0.10,"note":"0.10"}')->exactJson();

        self::assertEquals(['amount' => new JsonNumber('0.10'), 'note' => '0.10'], $fields);
    }

    #[TestWith(['amount=5'], 'a form')]
    #[TestWith(['5'], 'a number')]
    public function testRefusesToReadExactlyABodyThatIsNotJson(string $body): void
    {
        try {
            self::request($body)->exactJson();
            self::fail('It is read.');
        } catch (Problem $refusal) {
            self::assertSame('invalid_json', $refusal->errorCode);
        }
    }

    #[TestWith(['amount=5'], 'a form')]
    #[TestWith(['5'], 'a number')]
    public function testRefusesABodyThatIsNotJson(string $body): void
    {
        try {
            self::request($body)->json();
            self::fail('It is read.');
        } catch (Problem $refusal) {
            self::assertSame('invalid_json', $refusal->errorCode);
        }
    }

    #[TestWith([50_000, null], 'as many as a body of 1 MB can hold')]
    #[TestWith([50_001, 'too_large'], 'one more')]
    #[TestWith([50_001, 'too_large', ''], 'one more, in a list that never ends')]
    public function testReadsFiftyThousandValues(int $values, ?string $refused, string $end = ']'): void
    {
        $code = null;

        try {
            self::request('[' . str_repeat('1,', $values - 2) . "1{$end}")->exactJson();
        } catch (Problem $refusal) {
            $code = $refusal->errorCode;
        }

        self::assertSame($refused, $code);
    }

    private static function request(string $body = ''): WebhookRequest
    {
        return new WebhookRequest($body, new DateTimeImmutable(self::NOW), static fn(): string => '', 1_048_576);
    }
}

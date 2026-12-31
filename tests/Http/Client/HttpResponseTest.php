<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceFailed;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HttpResponseTest extends TestCase
{
    public function testGivesWhatTheServiceSays(): void
    {
        $response = new HttpResponse(201, '{"id":"ch_1"}', ['x-request-id' => '7']);

        self::assertSame([201, ['id' => 'ch_1']], [$response->status, $response->json()]);
        self::assertSame(['7', ''], [$response->header('X-Request-Id'), $response->header('ETag')]);
    }

    public function testKeepsTheDigitsOfANumberWithAPoint(): void
    {
        self::assertSame(['amount' => '12.50'], new HttpResponse(200, '{"amount":12.50}')->json());
    }

    #[TestWith([''], 'nothing')]
    #[TestWith(['<html>'], 'a page')]
    #[TestWith(['"text"'], 'one value')]
    public function testSaysWhenAServiceDoesNotAnswerJson(string $body): void
    {
        $response = new HttpResponse(200, $body);

        try {
            $response->json();
            self::fail('Nothing is thrown.');
        } catch (ServiceFailed $error) {
            self::assertSame($response, $error->response);
        }
    }

    #[TestWith(['', null], 'nothing')]
    #[TestWith(['0', 0], 'no wait')]
    #[TestWith(['120', 120], 'a number of seconds')]
    #[TestWith(['-5', null], 'a negative number')]
    #[TestWith(['99999999999999999999', null], 'a number that is too long')]
    #[TestWith(['soon', null], 'a word')]
    #[TestWith(['Fri, 31 Dec 1999 23:59:59 GMT', 0], 'a date that is over')]
    public function testSaysHowLongTheServiceAsksToWait(string $header, ?int $seconds): void
    {
        self::assertSame($seconds, new HttpResponse(503, headers: ['retry-after' => $header])->retryAfter());
    }

    public function testReadsADateToWaitFor(): void
    {
        $header = gmdate('D, d M Y H:i:s \G\M\T', time() + 100);

        $seconds = new HttpResponse(503, headers: ['retry-after' => $header])->retryAfter();

        self::assertGreaterThan(97, $seconds);
        self::assertLessThanOrEqual(100, $seconds);
    }

    /** @param array<string, string> $headers */
    #[TestWith([[], 'application/octet-stream'], 'a type that the service does not say')]
    #[TestWith([['content-type' => 'application/pdf'], 'application/pdf'], 'a type that it says')]
    public function testGivesItsBodyAsAFile(array $headers, string $type): void
    {
        $file = new HttpResponse(200, '%PDF', $headers)->file('invoice.pdf');

        self::assertSame(['invoice.pdf', $type, '%PDF'], [$file->name, $file->type, $file->content]);
    }

    public function testNeverShowsWhatTheServiceSaysAboutAPerson(): void
    {
        $response = new HttpResponse(200, '{"email":"ada@example.com"}', ['x-owner' => 'ada@example.com']);

        self::assertStringNotContainsString('ada', var_export($response->__debugInfo(), true));
    }
}

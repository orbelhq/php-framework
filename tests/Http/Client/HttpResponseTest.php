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

    public function testNeverShowsWhatTheServiceSaysAboutAPerson(): void
    {
        $response = new HttpResponse(200, '{"email":"ada@example.com"}', ['x-owner' => 'ada@example.com']);

        self::assertStringNotContainsString('ada', var_export($response->__debugInfo(), true));
    }
}

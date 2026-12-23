<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use PHPUnit\Framework\TestCase;

final class ApiDocsTest extends TestCase
{
    private static function client(string $debug): TestClient
    {
        $app = Api::with(['APP_DEBUG' => $debug, 'APP_NAME' => 'Shop', 'APP_VERSION' => '1.4.0']);
        $ping = Route::get('/ping', static fn(): array => ['pong' => true])->summary('Ping');

        return new TestClient($app->version(1, [$ping]));
    }

    public function testDevelopmentServesTheDocument(): void
    {
        $document = self::client('true')->get('/openapi.json');

        self::assertSame('3.1.0', $document->json()['openapi']);
        self::assertSame(['title' => 'Shop', 'version' => '1.4.0'], $document->json()['info']);
        self::assertArrayHasKey('/v1/ping', (array) $document->json()['paths']);
    }

    public function testDevelopmentServesThePageWithItsNonce(): void
    {
        $page = self::client('true')->get('/docs');
        $policy = $page->header('Content-Security-Policy');

        self::assertSame(200, $page->status());
        self::assertStringStartsWith('text/html', $page->header('Content-Type'));
        self::assertMatchesRegularExpression("/script-src 'nonce-[0-9a-f]{32}'/", $policy);
        self::assertStringEndsWith("; frame-ancestors 'none'", $policy);
        self::assertStringNotContainsString('{{nonce}}', (string) $page->response->getBody());
    }

    public function testProductionHidesThem(): void
    {
        $client = self::client('false');

        self::assertSame(404, $client->get('/docs')->status());
        self::assertSame(404, $client->get('/openapi.json')->status());
    }

    public function testOnlyGetAndHeadReachThem(): void
    {
        self::client('true')->post('/docs')->assertStatus(405)->assertHeader('Allow', 'GET, HEAD, OPTIONS');
        self::client('false')->post('/docs')->assertNotFound();
    }
}

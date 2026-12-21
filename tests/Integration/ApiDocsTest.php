<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use PHPUnit\Framework\TestCase;

final class ApiDocsTest extends TestCase
{
    private static function client(bool $debug): TestClient
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy(), $debug);
        $app->routes(self::routes(...));

        return new TestClient($app);
    }

    private static function routes(Router $router): void
    {
        $router->version(1, self::ping(...));
    }

    private static function ping(Router $router): void
    {
        $router->get('/ping', static fn(): array => ['pong' => true])->summary('Ping');
    }

    public function testDevelopmentServesTheDocument(): void
    {
        $document = self::client(debug: true)->get('/openapi.json');

        self::assertSame('3.1.0', $document->json()['openapi']);
        self::assertArrayHasKey('/v1/ping', (array) $document->json()['paths']);
    }

    public function testDevelopmentServesThePageWithItsNonce(): void
    {
        $page = self::client(debug: true)->get('/docs');
        $policy = $page->header('Content-Security-Policy');

        self::assertSame(200, $page->status());
        self::assertStringStartsWith('text/html', $page->header('Content-Type'));
        self::assertMatchesRegularExpression("/script-src 'nonce-[0-9a-f]{32}'/", $policy);
        self::assertStringEndsWith("; frame-ancestors 'none'", $policy);
        self::assertStringNotContainsString('{{nonce}}', (string) $page->response->getBody());
    }

    public function testProductionHidesThem(): void
    {
        $client = self::client(debug: false);

        self::assertSame(404, $client->get('/docs')->status());
        self::assertSame(404, $client->get('/openapi.json')->status());
    }

    public function testOnlyGetAndHeadReachThem(): void
    {
        self::assertSame(404, self::client(debug: true)->post('/docs')->status());
    }
}

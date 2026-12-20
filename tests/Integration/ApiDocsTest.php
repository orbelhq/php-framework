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
        $app->routes(static function (Router $router): void {
            $router->version(1, static function (Router $router): void {
                $router->get('/ping', static fn(): array => ['pong' => true])->summary('Ping');
            });
        });

        return new TestClient($app);
    }

    public function testDevelopmentServesTheDocumentAndThePage(): void
    {
        $client = self::client(debug: true);
        $document = $client->get('/openapi.json');
        $page = $client->get('/docs');

        self::assertSame('3.1.0', $document->json()['openapi']);
        self::assertArrayHasKey('/v1/ping', (array) $document->json()['paths']);
        self::assertSame(200, $page->status());
        self::assertStringStartsWith('text/html', $page->header('Content-Type'));
        $policy = $page->header('Content-Security-Policy');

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

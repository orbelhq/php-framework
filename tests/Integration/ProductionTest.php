<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Foundation\Application;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProductionTest extends TestCase
{
    #[TestWith(['local'])]
    #[TestWith(['development'])]
    #[TestWith(['testing'])]
    public function testDebugShowsTheErrorInDevelopment(string $environment): void
    {
        self::assertSame('secret', self::boom($environment)['detail'] ?? null);
    }

    #[TestWith(['production'])]
    #[TestWith(['staging'])]
    #[TestWith(['Local'])]
    #[TestWith([''])]
    public function testDebugIsIgnoredAnywhereElse(string $environment): void
    {
        $body = self::boom($environment);

        self::assertArrayNotHasKey('detail', $body);
        self::assertArrayNotHasKey('trace', $body);
    }

    public function testAppHostsNamesTheHostsOfTheApi(): void
    {
        $client = new TestClient(Api::with(['APP_HOSTS' => 'api.example.com, 192.0.2.1']));

        $client->get('/v1/none', headers: ['Host' => '192.0.2.1:8000'])->assertNotFound();
        $client->get('/v1/none', headers: ['Host' => 'evil.example'])->assertStatus(421);
    }

    public function testAWrongHostStopsTheStart(): void
    {
        $this->expectExceptionMessage('APP_HOSTS must be a host name or an IP address, not "*.example.com".');

        self::shop(['APP_HOSTS' => '*.example.com']);
    }

    /**
     * @param array<string, string> $settings
     */
    private static function shop(array $settings): Application
    {
        return Application::open(dirname(__DIR__) . '/Fixtures/Shop', $settings);
    }

    /**
     * @return array<mixed>
     */
    private static function boom(string $environment): array
    {
        $routes = [Route::get('/boom', static fn(): never => throw new RuntimeException('secret'))];
        $app = Api::of($routes, ['APP_ENV' => $environment, 'APP_DEBUG' => 'true']);

        return new TestClient($app)->get('/boom')->assertStatus(500)->json();
    }
}
